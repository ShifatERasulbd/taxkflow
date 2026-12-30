<?php

namespace App\Services\Subtasks;

use Illuminate\Support\Collection;

/**
 * What the requester's note asks of SubtaskPlanner ("only 3 steps", "add a review step", "no testing",
 * "assign to Sara", "spread across the team", "in parallel", "steps: a, b, c"). Whatever isn't one of
 * these instructions is kept as `context`: words that say what kind of work this is.
 */
final class PlannerNote
{
    private const NUMBERS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6,
        'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12];

    private const UNITS = '(?:steps?|sub-?\s?tasks?|tasks?|parts?|phases?|stages?|pieces?|items?|chunks?)';

    /**
     * @param  ?int  $count  how many steps exactly
     * @param  int  $delta  more (+) or fewer (−) steps than usual
     * @param  list<array{0: string, 1: ?string}>  $add  [phrase, 'start' | 'end' | null]
     * @param  list<string>  $remove  phrases whose steps to leave out
     * @param  list<int>  $assignees  who the note gives the work to
     * @param  list<string>  $items  steps the note lists itself
     */
    public function __construct(
        public readonly ?int $count = null,
        public readonly int $delta = 0,
        public readonly array $add = [],
        public readonly array $remove = [],
        public readonly array $assignees = [],
        public readonly bool $spread = false,
        public readonly bool $parallel = false,
        public readonly array $items = [],
        public readonly string $context = '',
    ) {}

    public function isEmpty(): bool
    {
        return $this == new self;
    }

    /** @param  Collection<int, array{id: int, name: string}>  $people  who may be named */
    public static function parse(string $note, Collection $people, ?int $requesterId): self
    {
        $note = trim($note);
        if ($note === '') {
            return new self;
        }
        $lower = mb_strtolower($note);
        $number = '(\d{1,2}|'.implode('|', array_keys(self::NUMBERS)).')';

        $delta = 0;
        if (preg_match('/\b(?:more|smaller)\s+(?:detail(?:ed)?\s+)?'.self::UNITS.'|\bmore detail|\bdetailed\b|\bgranular\b|\bbreak (?:it )?down (?:further|more)\b/u', $lower)) {
            $delta = 2;
        } elseif (preg_match('/\b(?:fewer|less|bigger|larger)\s+'.self::UNITS.'|\b(?:simpler|compact|shorter|high[- ]level)\b|\bkeep it (?:short|simple)\b/u', $lower)) {
            $delta = -2;
        }

        $parallel = (bool) preg_match('/\b(?:parallel|simultaneous(?:ly)?|at the same time|concurrent(?:ly)?|all at once)\b/u', $lower);
        $spread = (bool) preg_match('/\b(?:spread|share|distribute|divide|split)\b.{0,30}\b(?:team|people|everyone|members|colleagues|department|others)\b|\b(?:across|among|between)\s+(?:the\s+)?(?:team|people|department|everyone|members)\b|\bdifferent people\b|\bwhole team\b/u', $lower);
        $assignees = self::assignees($note, $lower, $people, $requesterId);

        // Each clause is an instruction or context; "remove the review and add testing" is two clauses
        $clauses = preg_split('/[\n.;!?]+|,(?!\d)|\s+(?:and|but|then)\s+(?=(?:add|include|insert|remove|skip|drop|no|without|only|just|assign|give|make|keep|split|spread)\b)/u', $note) ?: [];
        $count = null;
        $add = [];
        $remove = [];
        $context = [];
        foreach ($clauses as $clause) {
            $clause = trim($clause);
            if ($clause === '') {
                continue;
            }
            if (preg_match('/^(?:please\s+)?(?:also\s+)?(?:add|include|insert|plus)\b\s+(?:a|an|one|some|the|another)?\s*(.+)$/iu', $clause, $m)) {
                foreach (self::phrases($m[1]) as $phrase) {
                    $add[] = $phrase;
                }

                continue;
            }
            if (preg_match('/^(?:please\s+)?(?:no|without|remove|skip|drop|exclude|delete|omit|leave out|don\'?t (?:need|want|include|add)|do not (?:need|want|include|add))\b\s+(?:the|a|an|any)?\s*(.+)$/iu', $clause, $m)
                && ! preg_match('/^(?:more|less|fewer|longer|later|earlier)\b/iu', $m[1])) {
                foreach (self::phrases($m[1]) as [$phrase]) {
                    $remove[] = $phrase;
                }

                continue;
            }
            // "only 3 steps", "split it into four" (not in an "add …" clause: "add one step for review")
            $c = mb_strtolower($clause);
            if ($count === null && (preg_match('/\b'.$number.'\s*(?:-\s*)?'.self::UNITS.'\b/u', $c, $m)
                || preg_match('/\b(?:split|break|divide|cut)\b.{0,20}?\b(?:in|into)\s+'.$number.'\b/u', $c, $m)
                || preg_match('/\b(?:only|just|max(?:imum)?|at most|no more than|exactly|up to)\s+'.$number.'\b/u', $c, $m))) {
                $count = max(1, (int) (self::NUMBERS[$m[1]] ?? $m[1]));
            }
            // Clauses that only set the number, the people or the timing aren't context
            $isInstruction = preg_match('/\b\d{1,2}\b|\b(?:only|just|max|assign\w*|give|spread|share|parallel|same time|detail\w*|fewer|more|less|compact|simpler|shorter|me|myself)\b/iu', $clause);
            if (! $isInstruction) {
                $context[] = $clause;
            }
        }

        return new self(
            count: $count !== null ? min($count, 15) : null,
            delta: $delta,
            add: $add,
            remove: $remove,
            assignees: $assignees,
            spread: $spread,
            parallel: $parallel,
            items: Text::listItems($note, strict: true),
            context: implode('. ', $context),
        );
    }

    /**
     * "testing and a review step at the end" → [["testing", null], ["review", "end"]]
     *
     * @return list<array{0: string, 1: ?string}>
     */
    private static function phrases(string $text): array
    {
        $out = [];
        foreach (preg_split('/\s*(?:,|&|\band\b|\bplus\b)\s*/iu', $text) ?: [] as $phrase) {
            $where = null;
            if (preg_match('/\b(?:at the (?:start|beginning)|first|before (?:everything|anything|starting))\b/iu', $phrase)) {
                $where = 'start';
            } elseif (preg_match('/\b(?:at the end|last|final(?:ly)?|after (?:everything|all))\b/iu', $phrase)) {
                $where = 'end';
            }
            $phrase = preg_replace('/\b(?:at the (?:start|beginning|end)|before (?:everything|anything|starting)|after (?:everything|all)|at (?:the )?last|first|last|finally)\b/iu', '', $phrase);
            $phrase = preg_replace('/^(?:a|an|one|some|the|another|extra|separate|new|final)\s+/iu', '', trim($phrase));
            // "a step for client sign-off" → "client sign-off"; "a review step" → "review"
            $phrase = preg_replace('/^(?:steps?|stages?|phases?|sub-?\s?tasks?|tasks?)\s+(?:for|to|about|of|with)\s+/iu', '', $phrase);
            $phrase = trim(preg_replace('/\s+(?:steps?|stages?|phases?|sub-?\s?tasks?|tasks?)$/iu', '', $phrase), " \t.,;:'\"");
            if ($phrase !== '' && mb_strlen($phrase) <= 100) {
                $out[] = [$phrase, $where];
            }
        }

        return $out;
    }

    /**
     * People the note gives the work to: a full name anywhere, or a first name written with its
     * capital (so "mark the dates" isn't Mark), when the note talks about assigning; "me" = the requester.
     *
     * @return list<int>
     */
    private static function assignees(string $note, string $lower, Collection $people, ?int $requesterId): array
    {
        $assigning = preg_match('/\b(?:assign\w*|give|hand|allocat\w*|delegat\w*|between|among|split|share|spread|divide|distribute|only)\b|\b(?:all|everything|everyone|it|them)\s+(?:to|for)\b|\b(?:to|for|by)\s+\p{Lu}/u', $note);
        if (! $assigning) {
            return [];
        }

        $ids = [];
        if ($requesterId !== null && preg_match('/\b(?:to|for|by|assign|give)\s+(?:me|myself)\b|\b(?:only|just)\s+me\b|\bmyself\b/u', $lower)) {
            $ids[] = $requesterId;
        }

        $firstNames = $people->map(fn (array $p) => strtok(trim((string) $p['name']), ' '))->countBy();
        foreach ($people as $person) {
            $name = trim((string) $person['name']);
            if ($name === '') {
                continue;
            }
            $first = (string) strtok($name, ' ');
            $full = preg_match('/(?<![\p{L}])'.preg_quote(mb_strtolower($name), '/').'(?![\p{L}])/u', $lower);
            $byFirst = mb_strlen($first) >= 3 && ($firstNames[$first] ?? 0) === 1
                && preg_match('/(?<![\p{L}])'.preg_quote($first, '/').'(?![\p{L}])/u', $note);
            if ($full || $byFirst) {
                $ids[] = (int) $person['id'];
            }
        }

        return array_values(array_unique($ids));
    }
}
