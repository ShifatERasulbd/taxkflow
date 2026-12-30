<?php

namespace App\Services;

use App\Models\ProjectTask;
use App\Services\Subtasks\PlannerNote;
use App\Services\Subtasks\Text;
use App\Services\Subtasks\WorkTypes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * "Split into sub-tasks", worked out inside the app (no outside service, nothing to set up): breaks
 * one task into smaller ones, each with dates inside the task's start → due span and someone to do
 * it. Only suggests; SubtaskController saves the list once the user has reviewed it.
 *
 * Where the steps come from, first match wins:
 *  1. the requester's note, when it names the kind of work ("it's a marketing campaign") or lists steps;
 *  2. steps the task's description lists (bullets, numbers, "first …, then …, finally …");
 *  3. steps its title names ("Write, review and publish the newsletter");
 *  4. the kind of work its title, description, department and project point at (WorkTypes, typos
 *     allowed); a title like "Design and planning" joins two plans;
 *  5. a general plan.
 * The note can also set the number of steps, add or leave out steps, name who does them, spread them
 * across the team or run them in parallel (PlannerNote). Each "Suggest again" with the same note asks
 * for the next variant: more detailed, an alternative plan, more compact, then round again.
 */
class SubtaskPlanner
{
    /** A list the user wrote may run longer than a generated plan (SubtaskController::store takes 15) */
    public const MAX_SUBTASKS = 12;

    private const MAX_GENERATED = 8;

    /** How alike two step names must be to count as the same step */
    private const SAME_STEP = 0.6;

    /**
     * @param  Collection<int, array{id: int, name: string, department_id: ?int, department: ?string, open_tasks: int}>  $people
     *         who the sub-tasks may go to
     * @param  int  $variant  0 for the first suggestion, one more for each "Suggest again" with the same note
     * @param  ?int  $requesterId  the user asking (for "assign to me")
     * @return array{basis: string, subtasks: list<array{name: string, description: string, assigned_to: ?int, start_date: string, due_date: string}>}
     */
    public function suggest(ProjectTask $task, Collection $people, ?string $note = null, int $variant = 0, ?int $requesterId = null): array
    {
        $note = PlannerNote::parse((string) $note, $people, $requesterId);
        [$from, $to] = $this->span($task);
        $days = (int) $from->diffInDays($to) + 1;
        $mode = max(0, $variant) % 4; // 0 best · 1 more detailed · 2 an alternative · 3 more compact

        $candidates = $this->candidates($task, $note);
        $plan = $candidates[0];
        if ($mode === 2 && count($candidates) > 1) {
            // Each later round shows the next alternative
            $plan = $candidates[1 + intdiv(max(0, $variant), 4) % (count($candidates) - 1)];
        }
        $listed = $plan['listed'];
        $existing = $task->subtasks()->pluck('name')->all();

        $steps = $this->leaveOut($plan['steps'], $note->remove);
        $steps = $this->withoutExisting($steps, $existing, $listed);
        [$steps, $added] = $this->addSteps($steps, $note->add);

        if ($note->count !== null) {
            $target = min($note->count, self::MAX_SUBTASKS);
        } else {
            $target = $listed ? count($plan['steps']) : $this->countForDays($days);
            $target += match (true) {
                $listed && $mode === 3 => -intdiv($target, 3),
                $listed => 0,
                $mode === 1 => 2,
                $mode === 3 => -2,
                default => 0,
            };
            $target += $note->delta;
            if ($existing && ! $listed) {
                // The sub-tasks it has already count towards the plan's size
                $target -= count($existing);
            }
            $target = max($existing ? 0 : 2, min($target, $listed ? self::MAX_SUBTASKS : self::MAX_GENERATED)) + $added;
        }

        if (count($steps) > $target) {
            $steps = $listed ? $this->group($steps, $target) : $this->trim($steps, $target);
        } elseif (count($steps) < $target && $note->count !== null) {
            $steps = $this->expand($steps, $target);
        }

        $steps = $this->schedule($steps, $from, $to, $note->parallel);
        $steps = $this->assign($steps, $task, $people, $note, $requesterId);

        return [
            'basis' => $this->basis($plan, $mode, $note, $from->gt($task->start_date), $existing, $steps),
            'subtasks' => array_map(fn (array $step) => [
                'name' => Str::limit($step['name'], 147),
                'description' => Str::limit($step['description'], 2000),
                'assigned_to' => $step['assigned_to'],
                'start_date' => $step['start_date'],
                'due_date' => $step['due_date'],
            ], array_slice($steps, 0, self::MAX_SUBTASKS)),
        ];
    }

    /**
     * The plans this task could follow, best first.
     *
     * @return list<array{basis: string, steps: list<array>, listed: bool}>
     */
    private function candidates(ProjectTask $task, PlannerNote $note): array
    {
        $name = trim((string) $task->name);
        $description = Text::plain($task->description);
        $plans = [];

        if (count($note->items) >= 2) {
            $plans[] = ['basis' => 'Steps from your note', 'steps' => $this->listedSteps($note->items), 'listed' => true];
        }
        $fromNote = WorkTypes::rank([[$note->context, 3.0]]);
        if ($fromNote['scores']) {
            $type = array_key_first($fromNote['scores']);
            $plans[] = ['basis' => 'From your note: '.WorkTypes::labels([$type]), 'steps' => WorkTypes::steps($type, $name), 'listed' => false];
        }
        $items = Text::listItems($description);
        if (count($items) >= 2) {
            $plans[] = ['basis' => 'Steps listed in the task’s description', 'steps' => $this->listedSteps($items), 'listed' => true];
        }
        $items = Text::actionList($name);
        if ($items) {
            $plans[] = ['basis' => 'Steps named in the task’s title', 'steps' => $this->listedSteps($items), 'listed' => true];
        }

        // The kind of work: each part of a title like "Design and planning" on its own, then all the text together
        $readAs = [];
        $joined = [];
        foreach (count(Text::parts($name)) >= 2 ? Text::parts($name) : [] as $part) {
            $ranked = WorkTypes::rank([[$part, 3.0]]);
            if ($ranked['scores']) {
                $joined[] = array_key_first($ranked['scores']);
                $readAs += $ranked['readAs'];
            }
        }
        $joined = WorkTypes::inOrder(array_slice(array_values(array_unique($joined)), 0, 3));
        $whole = WorkTypes::rank([
            [$name, 3.0],
            [$note->context, 3.0],
            [$description, 1.5],
            [(string) $task->department?->name, 0.7],
            [(string) $task->project?->name, 0.5],
        ]);
        $readAs += $whole['readAs'];

        if (count($joined) >= 2) {
            $plans[] = ['basis' => 'Recognised: '.WorkTypes::labels($joined).$this->readAs($readAs, $joined), 'steps' => WorkTypes::combine($joined, $name), 'listed' => false];
        }
        foreach (array_slice(array_keys($whole['scores']), 0, 2) as $type) {
            $plans[] = ['basis' => 'Recognised: '.WorkTypes::labels([$type]).$this->readAs($readAs, [$type]), 'steps' => WorkTypes::steps($type, $name), 'listed' => false];
        }

        if (! $plans) {
            $plans[] = ['basis' => 'General plan: describe the work in a note (e.g. “a marketing campaign”) for a closer fit', 'steps' => WorkTypes::steps('general', $name), 'listed' => false];
        }
        $plans[] = ['basis' => 'Alternative: '.WorkTypes::labels(['iterative']), 'steps' => WorkTypes::steps('iterative', $name), 'listed' => false];

        return $plans;
    }

    /** " (read “Panning” as “planning”)" for the typos behind `$types` */
    private function readAs(array $readAs, array $types): string
    {
        $notes = [];
        foreach ($readAs as $word => [$keyword, $type]) {
            if (in_array($type, $types, true)) {
                $notes[$word] = '“'.Str::ucfirst($word).'” as “'.$keyword.'”';
            }
        }

        return $notes ? ' (read '.implode(', ', $notes).')' : '';
    }

    /** Steps from a list someone wrote: "Name: details" and long items keep the rest as the description */
    private function listedSteps(array $items): array
    {
        $last = count($items) - 1;

        return array_map(function (string $item, int $i) use ($last) {
            $name = $item;
            $description = '';
            if (preg_match('/^(.{2,60}?)\s*[:–—]\s+(.+)$/u', $item, $m)) {
                [$name, $description] = [$m[1], $m[2]];
            } elseif (mb_strlen($item) > 80) {
                $name = Str::limit(preg_split('/(?<=[.;:!?])\s|\s[–—(]\s?/u', $item)[0], 80);
                $description = $item;
            }
            $kind = Text::kindOf($name) ?? 'work';

            return [
                'name' => Str::ucfirst(trim($name)),
                'description' => Str::ucfirst(trim($description)),
                'weight' => in_array($kind, ['review', 'deliver'], true) ? 0.6 : 1.0,
                'kind' => $kind,
                'priority' => $i + 1,
                'phase' => $i === 0 ? 's' : ($i === $last ? 'e' : 'm'),
            ];
        }, $items, array_keys($items));
    }

    /** The note's "no testing", "skip the review": steps sharing a word with the phrase (or of its kind) go */
    private function leaveOut(array $steps, array $phrases): array
    {
        foreach ($phrases as $phrase) {
            $stems = Text::stems($phrase);
            $kind = Text::kindOf($phrase);
            $steps = array_values(array_filter($steps, fn (array $step) => ! array_intersect($stems, Text::stems($step['name']))
                && ! (in_array($kind, ['review', 'test'], true) && $step['kind'] === $kind)));
        }

        return $steps;
    }

    /**
     * Leaves out the work the task's sub-tasks already cover: steps named like one of them, and for a
     * generated plan, a review / test / hand-over step when one already exists.
     */
    private function withoutExisting(array $steps, array $existing, bool $listed): array
    {
        if (! $existing) {
            return $steps;
        }
        $kinds = array_filter(array_map([Text::class, 'kindOf'], $existing));

        return array_values(array_filter($steps, function (array $step) use ($existing, $kinds, $listed) {
            foreach ($existing as $name) {
                if (Text::similarity($name, $step['name']) >= self::SAME_STEP) {
                    return false;
                }
            }

            return $listed || ! (in_array($step['kind'], ['review', 'test', 'deliver'], true) && in_array($step['kind'], $kinds, true));
        }));
    }

    /**
     * The note's "add a review step": put where that kind of step belongs (or at the start / end when
     * the note says so), unless the plan already has it. Added steps are never trimmed away.
     *
     * @return array{0: list<array>, 1: int} the steps, how many were added
     */
    private function addSteps(array $steps, array $phrases): array
    {
        $added = 0;
        foreach ($phrases as [$phrase, $where]) {
            $new = WorkTypes::extraStep($phrase);
            $words = array_merge(Text::stems($phrase), Text::stems($new['name']));
            foreach ($steps as $i => $step) {
                // "add a review" when the plan has "Review with stakeholders" (not just any check)
                $sameKind = $step['kind'] === $new['kind'] && array_intersect($words, Text::stems($step['name']));
                if ($sameKind || Text::similarity($step['name'], $new['name']) >= self::SAME_STEP) {
                    $steps[$i]['priority'] = 0; // already there: keep it

                    continue 2;
                }
            }

            $at = count($steps);
            if ($where === 'start' || ($where === null && $new['phase'] === 's')) {
                $at = 0;
            } elseif ($where === null && $new['phase'] === 'e') {
                // A review comes before the hand-over
                while ($new['kind'] !== 'deliver' && $at > 0 && $steps[$at - 1]['kind'] === 'deliver') {
                    $at--;
                }
            } elseif ($where === null) {
                foreach ($steps as $i => $step) {
                    if ($step['phase'] === 'e') {
                        $at = $i;
                        break;
                    }
                }
            }
            unset($new['canonical']);
            array_splice($steps, $at, 0, [$new]);
            $added++;
        }

        return [$steps, $added];
    }

    /** A longer task gets more steps */
    private function countForDays(int $days): int
    {
        return match (true) {
            $days <= 1 => 3,
            $days <= 3 => 4,
            $days <= 7 => 5,
            $days <= 20 => 6,
            default => 7,
        };
    }

    /** Down to `$target` steps, the least important first (between equals, the later one) */
    private function trim(array $steps, int $target): array
    {
        while (count($steps) > max(0, $target)) {
            $drop = 0;
            foreach ($steps as $i => $step) {
                if ($step['priority'] >= $steps[$drop]['priority']) {
                    $drop = $i;
                }
            }
            array_splice($steps, $drop, 1);
        }

        return $steps;
    }

    /** Someone's own list in fewer steps: neighbours share one ("Collect data & Clean it") */
    private function group(array $steps, int $target): array
    {
        $target = max(1, $target);
        $groups = [];
        $offset = 0;
        for ($g = 0; $g < $target; $g++) {
            $size = (int) ceil((count($steps) - $offset) / ($target - $g));
            $chunk = array_slice($steps, $offset, $size);
            $offset += $size;
            if (count($chunk) === 1) {
                $groups[] = $chunk[0];

                continue;
            }

            $names = array_column($chunk, 'name');
            // "Book movers & pack the IT equipment" (but "QA" stays)
            $joined = implode(' & ', array_merge([$names[0]], array_map(
                fn (string $n) => preg_match('/^\p{Lu}\p{Ll}/u', $n) ? mb_strtolower(mb_substr($n, 0, 1)).mb_substr($n, 1) : $n,
                array_slice($names, 1),
            )));
            $groups[] = [
                'name' => mb_strlen($joined) <= 80 ? $joined : $names[0].' (+'.(count($names) - 1).' more)',
                'description' => implode("\n", array_map(fn (array $s) => '• '.$s['name'].($s['description'] !== '' ? ': '.$s['description'] : ''), $chunk)),
                'weight' => array_sum(array_column($chunk, 'weight')),
                'kind' => count(array_unique(array_column($chunk, 'kind'))) === 1 ? $chunk[0]['kind'] : 'work',
                'priority' => min(array_column($chunk, 'priority')),
                'phase' => $chunk[0]['phase'],
            ];
        }

        return $groups;
    }

    /** More steps than the plan has (the note asked for them): the biggest pieces of work are split in parts */
    private function expand(array $steps, int $target): array
    {
        if (! $steps) {
            return $steps;
        }
        foreach ($steps as $i => $step) {
            $steps[$i]['family'] ??= $i;
        }

        while (count($steps) < $target) {
            $biggest = 0;
            foreach ($steps as $i => $step) {
                if ($step['weight'] > $steps[$biggest]['weight']) {
                    $biggest = $i;
                }
            }
            $half = $steps[$biggest];
            $half['weight'] /= 2;
            array_splice($steps, $biggest, 1, [$half, $half]);
        }

        // "Create the design (1/2)", "Create the design (2/2)"
        $sizes = array_count_values(array_column($steps, 'family'));
        $seen = [];
        foreach ($steps as $i => $step) {
            $family = $step['family'];
            if ($sizes[$family] > 1) {
                $part = $seen[$family] = ($seen[$family] ?? 0) + 1;
                $steps[$i]['name'] = $step['name']." ({$part}/{$sizes[$family]})";
            }
            unset($steps[$i]['family']);
        }

        return $steps;
    }

    /**
     * Dates for each step, back to back in the plan's order, each getting a share of the days by its
     * weight. With more steps than days, neighbours share days; a one-day task (or "in parallel")
     * gives every step the whole span.
     */
    private function schedule(array $steps, Carbon $from, Carbon $to, bool $parallel): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $count = count($steps);
        $date = fn (int $offset) => $from->copy()->addDays(min($offset, $days - 1))->toDateString();

        if ($count === 0) {
            return [];
        }
        if ($parallel || $days === 1) {
            return array_map(fn (array $s) => $s + ['start_date' => $date(0), 'due_date' => $date($days - 1)], $steps);
        }

        $weights = array_map(fn (array $s) => max(0.1, (float) $s['weight']), $steps);
        $total = array_sum($weights);

        if ($days >= $count) {
            // A day each, the rest shared out by weight (largest remainders get the odd days)
            $extra = $days - $count;
            $exact = array_map(fn (float $w) => $extra * $w / $total, $weights);
            $lengths = array_map(fn (float $e) => 1 + (int) floor($e), $exact);
            $remainders = [];
            foreach ($exact as $i => $e) {
                $remainders[$i] = $e - floor($e);
            }
            arsort($remainders);
            foreach (array_slice(array_keys($remainders), 0, $days - array_sum($lengths)) as $i) {
                $lengths[$i]++;
            }

            $cursor = 0;
            foreach ($steps as $i => $step) {
                $steps[$i] += ['start_date' => $date($cursor), 'due_date' => $date($cursor + $lengths[$i] - 1)];
                $cursor += $lengths[$i];
            }

            return $steps;
        }

        $before = 0.0;
        foreach ($steps as $i => $step) {
            $after = $before + $weights[$i];
            $start = (int) floor($before / $total * $days);
            $end = max($start, (int) ceil(round($after / $total * $days, 6)) - 1);
            $steps[$i] += ['start_date' => $date($start), 'due_date' => $date($end)];
            $before = $after;
        }

        return $steps;
    }

    /**
     * Who does each step: the task's assignee (else the requester), with reviews going to the least
     * busy colleague in the task's department so a second person checks the work. A note naming
     * people, or asking to spread the work, shares it out between them, favouring those with fewer
     * open tasks in the period.
     */
    private function assign(array $steps, ProjectTask $task, Collection $people, PlannerNote $note, ?int $requesterId): array
    {
        $ids = $people->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! $ids) {
            return array_map(fn (array $s) => $s + ['assigned_to' => null], $steps);
        }

        $primary = match (true) {
            in_array((int) $task->assigned_to, $ids, true) => (int) $task->assigned_to,
            $requesterId !== null && in_array($requesterId, $ids, true) => $requesterId,
            default => $ids[0],
        };
        $openTasks = $people->mapWithKeys(fn (array $p) => [(int) $p['id'] => (int) $p['open_tasks']])->all();
        $team = $people
            ->filter(fn (array $p) => $task->department_id && (int) ($p['department_id'] ?? 0) === (int) $task->department_id && (int) $p['id'] !== $primary)
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $named = array_values(array_intersect($note->assignees, $ids));
        $pool = match (true) {
            (bool) $named => $named,
            $note->spread => array_values(array_unique(array_merge([$primary], $team ?: $ids))),
            default => null,
        };

        $given = array_fill_keys($ids, 0);
        // Busy now (open tasks) counts less than work from this plan; the assignee is slightly preferred
        $leastBusy = function (array $candidates, ?int $avoid) use (&$given, $openTasks, $primary): int {
            $candidates = count($candidates) > 1 ? array_values(array_diff($candidates, [$avoid])) : $candidates;
            $best = null;
            $bestScore = INF;
            foreach ($candidates as $id) {
                $score = $openTasks[$id] * 0.5 + $given[$id] * 1.5 - ($id === $primary ? 0.75 : 0);
                if ($score < $bestScore) {
                    [$best, $bestScore] = [$id, $score];
                }
            }

            return $best;
        };

        $lastWorker = null;
        foreach ($steps as $i => $step) {
            $isReview = $step['kind'] === 'review';
            $who = match (true) {
                $pool !== null => $leastBusy($pool, $isReview ? $lastWorker : null),
                $isReview && (bool) $team => $leastBusy($team, $lastWorker),
                default => $primary,
            };
            $given[$who]++;
            if (! $isReview) {
                $lastWorker = $who;
            }
            $steps[$i]['assigned_to'] = $who;
        }

        return $steps;
    }

    /** The task's own dates, from today when it has already started (days gone can't be worked) */
    private function span(ProjectTask $task): array
    {
        $start = $task->start_date->copy()->startOfDay();
        $due = $task->due_date->copy()->startOfDay();
        if ($due->lt($start)) {
            $due = $start->copy();
        }
        $today = Carbon::today();

        return [$today->gt($start) && $today->lte($due) ? $today : $start, $due];
    }

    /** One line on what the suggestion rests on, for the dialog */
    private function basis(array $plan, int $mode, PlannerNote $note, bool $fromToday, array $existing, array $steps): string
    {
        $parts = [$plan['basis']];
        if ($mode === 1 && ! $plan['listed']) {
            $parts[] = 'more detailed';
        } elseif ($mode === 3) {
            $parts[] = 'more compact';
        }
        if (! $note->isEmpty() && ! str_contains($plan['basis'], 'your note')) {
            $parts[] = 'adjusted to your note';
        }
        if ($existing) {
            $parts[] = $steps
                ? 'leaving out what its '.count($existing).' '.Str::plural('sub-task', count($existing)).' cover'
                : 'its '.count($existing).' '.Str::plural('sub-task', count($existing)).' already cover a plan this size; ask again or add a note for more';
        }
        if ($fromToday && $steps) {
            $parts[] = 'scheduled from today, as the task has already started';
        }

        return implode(' · ', $parts);
    }
}
