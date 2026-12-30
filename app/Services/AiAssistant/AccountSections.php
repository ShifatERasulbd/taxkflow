<?php

namespace App\Services\AiAssistant;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\RecurringTask;
use App\Models\Role;
use App\Models\UpdateTiming;
use App\Models\User;
use App\Models\WorkUpdate;
use App\Services\ChatService;
use App\Services\OnlineTimeTracker;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * One person's data in the app, written as short text for the AI Assistant (AccountData picks the parts a question
 * needs). Everything here only reads: no page loader that writes is called (RecurringTask::createDueTasks,
 * WorkUpdateSchedule::status, ChatService::markRead).
 *
 * Each part shows what the person's own pages show them, by the same rules:
 *  - their own tasks: My Tasks / Overview / Calendar (read-my-tasks, read-overview or read-calendar);
 *    tasks they created for others: they made them and may open them (Edit Task);
 *  - projects and their tasks: read-projects, their own company's projects (Project::visibleTo);
 *  - their team, its people's tasks, work updates and online time: My Team (the company's owner, or read-team);
 *  - Users (read-users), Departments, Roles, Update Timing, Recurring Tasks: the pages' own scopes (visibleTo);
 *  - chats: read-chat, and only the chats they take part in;
 *  - a super admin: everything, as on All Tasks and Organizations.
 * Anything their account cannot open is said to be out of reach, never shown.
 */
final class AccountSections
{
    /** The most items one list shows; the rest are counted */
    private const LIST = 10;

    private const PEOPLE = 25;

    private const MESSAGES = 8;

    private const TEXT = 160;

    private const STATUS = ['pending' => 'pending', 'in_progress' => 'in progress', 'completed' => 'completed'];

    private const PROJECT_STATUS = ['pending' => 'planning', 'in_progress' => 'in progress', 'on_hold' => 'on hold', 'completed' => 'completed'];

    private const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    private const TASK_RELATIONS = ['project:id,name,organization_id', 'department:id,name', 'assignee:id,name', 'creator:id,name'];

    private readonly bool $superAdmin;

    private readonly ?Organization $organization;

    /** The person's own timezone (their latest session), so "today" is their today */
    private readonly string $timezone;

    private readonly Carbon $today;

    public function __construct(
        private readonly User $user,
        private readonly ChatService $chat,
        private readonly OnlineTimeTracker $tracker,
    ) {
        $user->loadMissing(['roles.permissions:id,slug', 'directPermissions:id,slug', 'organization', 'department:id,name']);
        $this->superAdmin = $user->isSuperAdmin();
        $this->organization = $user->organization;
        $this->timezone = $tracker->timezoneOf($user, null);
        $this->today = Carbon::now($this->timezone)->startOfDay();
    }

    // ---------------------------------------------------------------- what the account can open

    public function isAsker(User $person): bool
    {
        return (int) $person->id === (int) $this->user->id;
    }

    private function can(string ...$slugs): bool
    {
        foreach ($slugs as $slug) {
            if ($this->user->hasPermission($slug)) {
                return true;
            }
        }

        return false;
    }

    private function seesOwnTasks(): bool
    {
        return $this->can('read-my-tasks', 'read-overview', 'read-calendar');
    }

    private function seesProjects(): bool
    {
        return $this->can('read-projects');
    }

    /** My Team: a company's owner, or a member holding read-team (TeamController::organizationFor) */
    private function seesTeam(): bool
    {
        return $this->organization !== null
            && ($this->organization->isOwnedBy($this->user) || $this->can('read-team'));
    }

    private function seesChat(): bool
    {
        return $this->can('read-chat');
    }

    /** Whose tasks, work updates and online time the person may look at: anyone for a super admin, else their team */
    private function seesWorkOf(User $person): bool
    {
        return $this->superAdmin
            || $person->is($this->user)
            || ($this->seesTeam() && (int) $person->organization_id === (int) $this->organization->id);
    }

    // ---------------------------------------------------------------- the person

    /** Who they are and what their account can use: given with every reply */
    public function person(): string
    {
        $user = $this->user;
        $company = $this->organization
            ? $this->organization->name.($this->organization->isOwnedBy($user) ? ' (they own it)' : '')
            : 'none';
        $roles = $user->roles->pluck('name')->filter()->implode(', ') ?: 'none';

        return implode("\n", [
            'THE PERSON YOU ARE TALKING TO (signed in):',
            "- Name: {$user->name} · email: {$user->email}",
            "- Company: {$company} · Department: ".($user->department?->name ?? 'none')." · Roles: {$roles}",
            '- Now: '.Carbon::now($this->timezone)->format('l j M Y, H:i')." ({$this->timezone})",
            '- Their account can use: '.$this->access(),
        ]);
    }

    /** "Chat (Use Chat, Start Chats); Overview; Projects (all); ..." from the pages of Roles */
    private function access(): string
    {
        if ($this->superAdmin) {
            return 'every page and action (super admin), including All Tasks and Organizations';
        }

        $owner = $this->organization?->isOwnedBy($this->user) === true;
        $pages = [];
        foreach (Permission::PAGES as $category => $page) {
            if ($category === 'team' && $this->organization === null) {
                continue;
            }
            $held = [];
            foreach ($page['actions'] as $action => $label) {
                if (($category === 'team' && $owner) || $this->user->hasPermission("{$action}-{$category}")) {
                    $held[] = $label;
                }
            }
            if ($held === []) {
                continue;
            }
            $pages[] = match (true) {
                count($page['actions']) === 1 => $page['label'],
                count($held) === count($page['actions']) => $page['label'].' (all)',
                default => $page['label'].' ('.implode(', ', $held).')',
            };
        }

        return $pages === [] ? 'no pages' : implode('; ', $pages);
    }

    /** Their account in more detail (asked "who am I", "my role", ...) */
    public function account(): string
    {
        $user = $this->user;
        $lines = ['Your account:'];
        $lines[] = '- Joined: '.($user->created_at ? $this->day($user->created_at) : 'unknown');
        $place = collect([$user->city, $user->state, $user->country_code])->filter()->implode(', ');
        if ($place !== '') {
            $lines[] = "- Location: {$place}";
        }
        if ($this->organization) {
            $owner = $this->organization->owner()->value('name');
            $lines[] = "- Company: {$this->organization->name}".($owner ? " (owner: {$owner})" : '');
        }
        $extra = $user->directPermissions->pluck('slug')->all();
        if (! $this->superAdmin && $extra !== []) {
            $lines[] = '- Extra access given to you directly: '.implode(', ', $extra);
        }
        $lines[] = '- To change your name or password: your profile. Access is changed by an administrator under Roles.';

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------- tasks

    /** Live tasks: stand-alone ones and those of projects that still exist (a deleted project's drop off, as on My Tasks) */
    private function tasks(): Builder
    {
        return $this->liveTasks()->with(self::TASK_RELATIONS)->withSubtaskCounts();
    }

    /** The same tasks, without relations, for counting */
    private function liveTasks(): Builder
    {
        return ProjectTask::query()->where(fn (Builder $q) => $q->whereNull('project_tasks.project_id')->orWhereHas('project'));
    }

    public function myTasks(): string
    {
        if (! $this->seesOwnTasks()) {
            return "Your tasks: this account can't open My Tasks, Overview or Calendar, so its tasks are not shown.";
        }

        return $this->taskSummary('Your tasks (assigned to you)', fn (Builder $q) => $q->where('assigned_to', $this->user->id), false);
    }

    /** Tasks they created for other people (they may open each one: Edit Task); null when there are none */
    public function tasksGiven(): ?string
    {
        $scope = fn (Builder $q) => $q->where('created_by', $this->user->id)
            ->where(fn (Builder $w) => $w->whereNull('assigned_to')->orWhere('assigned_to', '!=', $this->user->id));

        if (! $this->tasks()->where($scope)->exists()) {
            return null;
        }

        return $this->taskSummary('Tasks you created for other people', $scope, true);
    }

    /**
     * "Title: 4 open (1 overdue, 2 in progress) and 6 completed." + the open ones grouped by when they are due + the
     * latest completed ones.
     */
    private function taskSummary(string $title, Closure $scope, bool $withAssignee, int $limit = self::LIST): string
    {
        $open = $this->tasks()->where($scope)->where('status', '!=', 'completed')
            ->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')->limit(300)->get();
        $doneCount = $this->tasks()->where($scope)->where('status', 'completed')->count();

        if ($open->isEmpty() && $doneCount === 0) {
            return "{$title}: none.";
        }

        $overdue = $open->filter(fn (ProjectTask $t) => $this->isOverdue($t))->count();
        $inProgress = $open->where('status', 'in_progress')->count();
        $lines = ["{$title}: {$open->count()} open ({$overdue} overdue, {$inProgress} in progress) and {$doneCount} completed."];
        array_push($lines, ...$this->openTaskLines($open, $withAssignee, $limit));

        if ($doneCount > 0) {
            $lines[] = 'Latest completed:';
            $done = $this->tasks()->where($scope)->where('status', 'completed')->latest('updated_at')->limit(3)->get();
            foreach ($done as $task) {
                $lines[] = '- "'.$this->name($task->name).'"'.($withAssignee ? ' · by '.($task->assignee?->name ?? 'nobody') : '')
                    .' · completed (last changed '.$this->day($task->updated_at->copy()->setTimezone($this->timezone)).')';
            }
        }

        return implode("\n", $lines);
    }

    /** Open tasks under "Overdue", "Due today", "Coming up" and "No due date", most urgent first */
    private function openTaskLines(Collection $open, bool $withAssignee, int $limit): array
    {
        $groups = ['Overdue' => [], 'Due today' => [], 'Coming up' => [], 'No due date' => []];
        foreach ($open as $task) {
            $days = $task->due_date ? $this->daysFromToday($task->due_date) : null;
            $group = match (true) {
                $days === null => 'No due date',
                $days < 0 => 'Overdue',
                $days === 0 => 'Due today',
                default => 'Coming up',
            };
            $groups[$group][] = $task;
        }

        $lines = [];
        $shown = 0;
        foreach ($groups as $label => $tasks) {
            if ($tasks === [] || $shown >= $limit) {
                continue;
            }
            $lines[] = $label.' ('.count($tasks).'):';
            foreach (array_slice($tasks, 0, $limit - $shown) as $task) {
                $lines[] = $this->taskLine($task, $withAssignee);
                $shown++;
            }
        }
        if ($open->count() > $shown) {
            $lines[] = '- ... and '.($open->count() - $shown).' more open';
        }

        return $lines;
    }

    private function taskLine(ProjectTask $task, bool $withAssignee): string
    {
        $parts = ['"'.$this->name($task->name).'"', self::STATUS[$task->status] ?? $task->status, $this->due($task)];
        if ($withAssignee) {
            $parts[] = 'for '.($task->assignee ? ($task->assignee->is($this->user) ? 'you' : $task->assignee->name) : 'nobody');
        }
        $parts[] = $task->project ? 'project '.$task->project->name : 'no project';
        if ($task->department) {
            $parts[] = $task->department->name;
        }
        if ((int) $task->subtasks_count > 0) {
            $parts[] = "{$task->subtasks_completed_count} of {$task->subtasks_count} sub-tasks done";
        }
        if ($task->recurring_task_id) {
            $parts[] = 'repeats';
        }

        return '- '.implode(' · ', $parts);
    }

    /** One task in full, found by its name in the question */
    public function task(ProjectTask $task): string
    {
        $task->loadMissing([...self::TASK_RELATIONS, 'parent:id,name', 'recurringTask:id,frequency', 'subtasks.assignee:id,name']);
        $lines = ['Task "'.$this->name($task->name).'":'];
        $lines[] = '- Status: '.(self::STATUS[$task->status] ?? $task->status).' · '.$this->due($task)
            .($task->start_date ? ' · starts '.$this->day($task->start_date) : '');
        $lines[] = '- For: '.($task->assignee?->name ?? 'nobody').' · created by '.($task->creator?->name ?? 'unknown')
            .' · '.($task->project ? 'project '.$task->project->name : 'no project')
            .($task->department ? ' · '.$task->department->name : '');
        if (trim((string) $task->description) !== '') {
            $lines[] = '- Description: '.Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $task->description))), 300);
        }
        if ($task->parent) {
            $lines[] = '- Split from: "'.$this->name($task->parent->name).'"';
        }
        if ($task->recurringTask) {
            $lines[] = '- Repeats '.$task->recurringTask->frequency;
        }
        if ($task->subtasks->isNotEmpty()) {
            $lines[] = '- Sub-tasks:';
            foreach ($task->subtasks->take(self::LIST) as $sub) {
                $lines[] = '  - "'.$this->name($sub->name).'" · '.(self::STATUS[$sub->status] ?? $sub->status).' · '.$this->due($sub)
                    .' · for '.($sub->assignee?->name ?? 'nobody');
            }
        }

        return implode("\n", $lines);
    }

    /** The tasks whose name is written in the question, among those the person may see */
    public function tasksNamedIn(string $message): Collection
    {
        if (mb_strlen($message) < 5) {
            return collect();
        }

        return $this->tasks()
            ->whereRaw('char_length(project_tasks.name) >= 5')
            ->whereRaw("? like concat('%', project_tasks.name, '%')", [$message])
            ->where(fn (Builder $q) => $this->visibleTasks($q))
            ->orderByDesc('id')
            ->limit(2)
            ->get();
    }

    /** Which tasks the person may see at all */
    private function visibleTasks(Builder $query): Builder
    {
        if ($this->superAdmin) {
            return $query;
        }

        $query->where('created_by', $this->user->id);
        if ($this->seesOwnTasks()) {
            $query->orWhere('assigned_to', $this->user->id);
        }
        if ($this->seesProjects()) {
            $query->orWhereHas('project', fn (Builder $p) => $p->visibleTo($this->user));
        }
        if ($this->seesTeam()) {
            $query->orWhereHas('assignee', fn (Builder $u) => $u->where('organization_id', $this->organization->id));
        }

        return $query;
    }

    // ---------------------------------------------------------------- calendar

    /** The next $days days, as the Calendar shows them: their tasks (and their company's project tasks with read-projects) */
    public function calendar(int $days = 14): string
    {
        if (! $this->can('read-calendar', 'read-overview')) {
            return "Calendar: this account can't open the Calendar or Overview.";
        }

        $to = $this->today->copy()->addDays($days);
        $tasks = $this->tasks()
            ->where('status', '!=', 'completed')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', $this->today->toDateString())
            ->whereDate('due_date', '<=', $to->toDateString())
            ->where(function (Builder $q): void {
                $q->where('assigned_to', $this->user->id);
                if ($this->seesProjects()) {
                    $q->orWhereHas('project', fn (Builder $p) => $p->visibleTo($this->user));
                }
            })
            ->orderBy('due_date')->orderBy('id')->limit(200)->get();

        $byDay = [];
        foreach ($tasks as $task) {
            $who = $task->assignee?->is($this->user) ? 'you' : ($task->assignee?->name ?? 'nobody');
            $byDay[$task->due_date->toDateString()][] = '"'.$this->name($task->name).'" ('.$who.($task->project ? ', '.$task->project->name : '').')';
        }

        // Repeat dates whose copy is not added yet (the Calendar's scheduled tasks; read-calendar only)
        if ($this->can('read-calendar')) {
            $rules = RecurringTask::query()
                ->with('assignee:id,name,deleted_at')
                ->where('status', 'active')
                ->whereDate('next_date', '<=', $to->toDateString())
                ->where(function (Builder $q): void {
                    $q->where('assigned_to', $this->user->id);
                    if ($this->seesProjects()) {
                        $q->orWhereHas('project', fn (Builder $p) => $p->visibleTo($this->user));
                    }
                })
                ->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'))
                ->get()
                ->reject(fn (RecurringTask $rule) => ! $rule->assignee || $rule->assignee->trashed());
            foreach ($rules as $rule) {
                $who = $rule->assignee->is($this->user) ? 'you' : $rule->assignee->name;
                foreach ($rule->upcomingOccurrences(Carbon::parse($this->today->toDateString()), Carbon::parse($to->toDateString())) as $date) {
                    $due = $date->copy()->addDays($rule->duration_days)->toDateString();
                    if ($due <= $to->toDateString()) {
                        $byDay[$due][] = '"'.$this->name($rule->name).'" ('.$who.', repeating, not added yet)';
                    }
                }
            }
        }

        if ($byDay === []) {
            return "Calendar, the next {$days} days: nothing is due.";
        }

        ksort($byDay);
        $lines = ["Calendar, the next {$days} days (open tasks by due date):"];
        foreach (array_slice($byDay, 0, 14, true) as $date => $items) {
            $day = Carbon::parse($date, $this->timezone);
            $relative = match ($this->daysFromToday($day)) {
                0 => ' (today)',
                1 => ' (tomorrow)',
                default => '',
            };
            $more = count($items) > 6 ? ' and '.(count($items) - 6).' more' : '';
            $lines[] = '- '.$this->day($day).$relative.': '.implode('; ', array_slice($items, 0, 6)).$more;
        }

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------- projects

    public function projects(): string
    {
        if (! $this->seesProjects()) {
            return "Projects: this account can't open Projects.";
        }

        $byStatus = Project::query()->visibleTo($this->user)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $total = (int) $byStatus->sum();
        if ($total === 0) {
            return 'Projects you can see: none.';
        }

        $statuses = collect(self::PROJECT_STATUS)
            ->map(fn (string $label, string $status) => ((int) ($byStatus[$status] ?? 0))." {$label}")
            ->implode(', ');
        $projects = Project::query()->visibleTo($this->user)->with('organization:id,name')
            ->orderByRaw("status = 'completed'")->orderByRaw('end_date is null')->orderBy('end_date')->orderBy('id')
            ->limit(self::LIST)->get();
        $counts = $this->projectTaskCounts($projects->pluck('id')->all());

        $lines = ["Projects you can see: {$total} ({$statuses})."];
        foreach ($projects as $project) {
            $lines[] = '- '.$this->projectLine($project, $counts[$project->id] ?? null);
        }
        if ($total > $projects->count()) {
            $lines[] = '- ... and '.($total - $projects->count()).' more';
        }

        return implode("\n", $lines);
    }

    /** One project in full, with its open tasks */
    public function project(Project $project): string
    {
        $project->loadMissing('organization:id,name');
        $lines = ['Project '.$this->projectLine($project, $this->projectTaskCounts([$project->id])[$project->id] ?? null)];
        if (trim((string) $project->description) !== '') {
            $lines[] = '- Description: '.Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $project->description))), 300);
        }
        $lines[] = $this->taskSummary('Its tasks', fn (Builder $q) => $q->where('project_id', $project->id), true, 15);

        return implode("\n", $lines);
    }

    private function projectLine(Project $project, ?object $counts): string
    {
        $parts = ['"'.$this->name($project->name).'"', self::PROJECT_STATUS[$project->status] ?? $project->status];
        if ($project->start_date || $project->end_date) {
            $parts[] = ($project->start_date ? $this->day($project->start_date) : '?').' to '.($project->end_date ? $this->day($project->end_date) : '?');
        }
        if ($project->end_date && $project->status !== 'completed') {
            $days = $this->daysFromToday($project->end_date);
            $parts[] = match (true) {
                $days < 0 => 'past its end date by '.$this->days(-$days),
                $days === 0 => 'ends today',
                default => 'ends in '.$this->days($days),
            };
        }
        if ($this->superAdmin && $project->organization) {
            $parts[] = 'company '.$project->organization->name;
        }
        $total = (int) ($counts->total ?? 0);
        $done = (int) ($counts->completed ?? 0);
        $parts[] = $total === 0
            ? 'no tasks yet'
            : "{$total} tasks: {$done} completed, ".((int) ($counts->overdue ?? 0)).' overdue, '.((int) round($done / $total * 100)).'% done';

        return implode(' · ', $parts);
    }

    /** project id => { total, completed, overdue } */
    private function projectTaskCounts(array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        return ProjectTask::query()
            ->whereIn('project_id', $projectIds)
            ->selectRaw('project_id, count(*) as total')
            ->selectRaw("sum(case when status = 'completed' then 1 else 0 end) as completed")
            ->selectRaw("sum(case when status <> 'completed' and due_date < ? then 1 else 0 end) as overdue", [$this->today->toDateString()])
            ->groupBy('project_id')
            ->toBase()
            ->get()
            ->keyBy('project_id')
            ->all();
    }

    // ---------------------------------------------------------------- people

    /** My Team (a super admin: everyone, as on All Tasks) */
    public function team(): string
    {
        if ($this->superAdmin && ! $this->seesTeam()) {
            return $this->peopleList('Everyone (you are super admin)', User::query(), true);
        }
        if (! $this->seesTeam()) {
            return $this->organization
                ? "My Team: this account can't open My Team, so the company's people are not shown."
                : 'My Team: this account belongs to no company, so it has no team.';
        }

        return $this->peopleList("Your team at {$this->organization->name}", $this->organization->members()->getQuery(), false);
    }

    /** The Users page: every account (read-users) */
    public function users(): string
    {
        if (! $this->can('read-users')) {
            return $this->team();
        }

        return $this->peopleList('All users (the Users page)', User::query(), true);
    }

    private function peopleList(string $title, Builder $people, bool $withCompany): string
    {
        $total = (clone $people)->count();
        $members = $people->with(['roles:id,name', 'department:id,name', 'organization:id,name,owner_id'])
            ->orderBy('name')->limit(self::PEOPLE)->get();

        // Open / overdue tasks of each, where the person may see their work
        $ids = $members->filter(fn (User $m) => $this->seesWorkOf($m))->pluck('id')->all();
        $counts = $ids === [] ? collect() : $this->liveTasks()
            ->whereIn('assigned_to', $ids)
            ->where('status', '!=', 'completed')
            ->selectRaw('assigned_to, count(*) as open')
            ->selectRaw('sum(case when due_date < ? then 1 else 0 end) as overdue', [$this->today->toDateString()])
            ->groupBy('assigned_to')
            ->toBase()
            ->get()
            ->keyBy('assigned_to');
        $online = $this->tracker->onlineAmong($members->pluck('id')->all());

        $lines = ["{$title}: {$total} people."];
        foreach ($members as $member) {
            $parts = [$member->name.($member->is($this->user) ? ' (you)' : '')];
            if ((int) $member->organization?->owner_id === (int) $member->id) {
                $parts[] = 'company owner';
            }
            if ($withCompany) {
                $parts[] = $member->organization ? 'company '.$member->organization->name : 'no company';
            }
            $parts[] = $member->roles->pluck('name')->implode(', ') ?: 'no role';
            $parts[] = $member->department?->name ?? 'no department';
            if (in_array($member->id, $ids, true)) {
                $row = $counts->get($member->id);
                $parts[] = ((int) ($row->open ?? 0)).' open tasks, '.((int) ($row->overdue ?? 0)).' overdue';
            }
            $parts[] = in_array($member->id, $online, true) ? 'online now' : 'offline';
            $lines[] = '- '.implode(' · ', $parts);
        }
        if ($total > $members->count()) {
            $lines[] = '- ... and '.($total - $members->count()).' more';
        }

        return implode("\n", $lines);
    }

    /** The people whose names the person may come across in the app, for finding names in a question */
    public function visiblePeople(): Collection
    {
        $query = User::query()->select(['id', 'name', 'organization_id']);

        if ($this->superAdmin || $this->can('read-users')) {
            return $query->orderBy('id')->limit(2000)->get();
        }

        $sameCompany = $this->seesTeam() || $this->seesChat() || $this->seesProjects()
            || $this->can('read-departments', 'read-roles', 'assign-task');

        return $query
            ->where(function (Builder $q) use ($sameCompany): void {
                $q->whereKey($this->user->id);
                if ($sameCompany && $this->organization) {
                    $q->orWhere('organization_id', $this->organization->id);
                } elseif ($this->seesChat() && ! $this->organization) {
                    $q->orWhereIn('id', $this->chat->contacts($this->user)->select('users.id'));
                }
            })
            ->limit(2000)
            ->get();
    }

    /** One person, as far as the person asking may see them */
    public function someone(User $person): string
    {
        $person->loadMissing(['roles:id,name', 'department:id,name', 'organization:id,name,owner_id']);
        $you = $person->is($this->user);
        $name = $you ? 'You' : $person->name;
        $seesWork = $this->seesWorkOf($person);
        $online = in_array($person->id, $this->tracker->onlineAmong([$person->id]), true);

        $about = [$person->name.($you ? ' (you)' : '')];
        if ($seesWork || $this->can('read-users', 'read-roles')) {
            $about[] = 'email '.$person->email;
            $about[] = 'roles: '.($person->roles->pluck('name')->implode(', ') ?: 'none');
        }
        $about[] = 'department: '.($person->department?->name ?? 'none');
        $about[] = 'company: '.($person->organization?->name ?? 'none').((int) $person->organization?->owner_id === (int) $person->id ? ' (owner)' : '');
        $about[] = $online ? 'online now' : 'offline';
        $sections = ['About '.implode(' · ', $about)];

        if ($seesWork) {
            $sections[] = $this->taskSummary(($you ? 'Your' : "{$person->name}'s").' tasks', fn (Builder $q) => $q->where('assigned_to', $person->id), false, 8);
            $sections[] = $this->updatesOf($person, $name);
            $sections[] = $this->onlineOf($person, $name);
        } else {
            if ($this->seesProjects()) {
                $sections[] = $this->taskSummary("{$person->name}'s tasks on projects you can see", fn (Builder $q) => $q
                    ->where('assigned_to', $person->id)
                    ->whereHas('project', fn (Builder $p) => $p->visibleTo($this->user)), false, 8);
            }
            $given = fn (Builder $q) => $q->where('assigned_to', $person->id)->where('created_by', $this->user->id);
            if ($this->tasks()->where($given)->exists()) {
                $sections[] = $this->taskSummary("Tasks you created for {$person->name}", $given, false, 8);
            }
            if (! $this->seesProjects()) {
                $sections[] = "{$person->name}'s other tasks, work updates and online time: only their company's My Team (or a super admin) can see them.";
            }
        }

        if (! $you && $this->seesChat()) {
            $direct = Conversation::query()->for($this->user)
                ->where('type', Conversation::DIRECT)
                ->where('direct_key', Conversation::directKey($this->user->id, $person->id))
                ->first();
            $sections[] = $direct ? $this->messages($direct, "Your chat with {$person->name}") : "You have no chat with {$person->name} yet.";
        }

        return implode("\n", $sections);
    }

    // ---------------------------------------------------------------- work updates and online time

    /** Their own work updates: whether they are asked, the one due now, the latest given */
    public function workUpdates(): string
    {
        $lines = [];
        $timing = UpdateTiming::forUser($this->user);
        if ($timing === null) {
            $lines[] = 'Work updates: you are not asked for work updates'
                .($this->superAdmin || $this->user->ownsOrganization() ? ' (super admins and company owners never are).' : ' (no Update Timing is set for your company).');
        } else {
            $lines[] = 'Work updates: your company asks you for one every '.UpdateTiming::label($timing->seconds()).'.';
            $open = WorkUpdate::query()->where('user_id', $this->user->id)->open()->oldest('due_at')->first();
            if ($open) {
                $lines[] = '- One is due now (since '.$this->time($open->due_at).').';
            }
        }
        $lines[] = $this->updatesOf($this->user, 'You');

        if ($this->can('read-update-timings')) {
            $timings = UpdateTiming::query()->visibleTo($this->user)->with('organization:id,name')->orderByDesc('id')->limit(self::LIST)->get();
            $lines[] = 'Update Timing settings you can see: '.($timings->isEmpty() ? 'none' : $timings
                ->map(fn (UpdateTiming $t) => $t->updateInterval.' ('.($t->organization?->name ?? 'default for companies without their own').')')
                ->implode('; ')).'.';
        }

        return implode("\n", $lines);
    }

    private function updatesOf(User $person, string $name): string
    {
        $updates = WorkUpdate::query()->where('user_id', $person->id)
            ->with('task:id,name')
            ->orderByRaw('coalesce(submitted_at, due_at) desc')
            ->limit(5)->get();
        if ($updates->isEmpty()) {
            return "{$name}: no work updates yet.";
        }

        $lines = ["{$name}: latest work updates:"];
        foreach ($updates as $update) {
            $lines[] = $update->submitted_at
                ? '- Given '.$this->time($update->submitted_at).': "'.Str::limit((string) $update->body, 120).'"'
                    .($update->task ? ' (task "'.$this->name($update->task->name).'")' : '')
                    .($update->lateSeconds() > WorkUpdate::ON_TIME_GRACE_SECONDS ? ' · late' : ' · on time')
                : '- Due '.$this->time($update->due_at).': not given';
        }

        return implode("\n", $lines);
    }

    public function onlineTime(): string
    {
        return $this->onlineOf($this->user, 'You');
    }

    private function onlineOf(User $person, string $name): string
    {
        $summary = $this->tracker->summary($person, $this->tracker->timezoneOf($person, $this->timezone), 7);
        $today = $summary['days'][0]['seconds'] ?? 0;
        $line = "{$name}: online time today ".$this->duration($today).', last 7 days '.$this->duration((int) $summary['total_seconds']);
        if ($summary['current']) {
            $line .= ' · online now (since '.$this->time(Carbon::parse($summary['current']['online_since'])).')';
        } elseif ($summary['last_seen_at']) {
            $line .= ' · last seen '.$this->time(Carbon::parse($summary['last_seen_at']));
        }
        $days = collect($summary['days'])->map(fn (array $d) => $this->day(Carbon::parse($d['date'], $this->timezone)).' '.$this->duration($d['seconds']))->implode(', ');

        return $line.".\n- Per day: {$days}.";
    }

    // ---------------------------------------------------------------- chats

    public function chats(bool $withUnread): string
    {
        if (! $this->seesChat()) {
            return "Chat: this account can't use Chat.";
        }

        $conversations = $this->chat->conversationsFor($this->user);
        if ($conversations->isEmpty()) {
            return 'Your chats: none yet.';
        }

        $unread = $conversations->sum('unread_count');
        $lines = ["Your chats: {$conversations->count()}, with {$unread} unread messages in ".$conversations->where('unread_count', '>', 0)->count().' of them.'];
        foreach ($conversations->take(self::MESSAGES) as $c) {
            $kind = $c['type'] === Conversation::GROUP ? 'group, '.count($c['participants']).' people' : 'direct chat';
            $last = $c['last_message'];
            $lastText = $last === null ? 'no messages yet' : 'last message '.$this->time(Carbon::parse($last['created_at'])).', '
                .($last['mine'] ? 'you' : ($last['sender']['name'] ?? 'someone')).': '.$this->messageText($last['body'], $last['deleted'], count($last['attachments']));
            $lines[] = "- {$c['name']} ({$kind}) · {$c['unread_count']} unread · {$lastText}";
        }

        if ($withUnread && $unread > 0) {
            $lines[] = 'Unread messages (newest '.self::MESSAGES.' at most):';
            $messages = ChatMessage::query()
                ->with(['sender:id,name', 'attachments:id,chat_message_id'])
                ->join('conversation_participants as mine', fn ($join) => $join
                    ->on('mine.conversation_id', '=', 'chat_messages.conversation_id')
                    ->where('mine.user_id', '=', $this->user->id))
                ->whereRaw('chat_messages.id > coalesce(mine.last_read_message_id, 0)')
                ->where(fn ($q) => $q->whereNull('chat_messages.user_id')->orWhere('chat_messages.user_id', '!=', $this->user->id))
                ->select('chat_messages.*')
                ->orderByDesc('chat_messages.id')
                ->limit(self::MESSAGES)
                ->get()
                ->reverse();
            $names = $conversations->pluck('name', 'id');
            foreach ($messages as $message) {
                $lines[] = '- '.$this->time($message->created_at).' · '.($names[$message->conversation_id] ?? 'chat').' · '
                    .($message->sender?->name ?? 'someone').': '.$this->messageText($message->body, false, $message->attachments->count());
            }
        }

        return implode("\n", $lines);
    }

    /** The latest messages of one of their chats, oldest first */
    public function messages(Conversation $conversation, string $title): string
    {
        $messages = $conversation->messages()->withTrashed()
            ->with(['sender:id,name', 'attachments:id,chat_message_id'])
            ->orderByDesc('id')->limit(self::MESSAGES)->get()->reverse();
        if ($messages->isEmpty()) {
            return "{$title}: no messages yet.";
        }

        $lines = ["{$title} (latest messages, oldest first):"];
        foreach ($messages as $message) {
            $who = $message->kind === ChatMessage::SYSTEM ? 'app' : ((int) $message->user_id === $this->user->id ? 'You' : ($message->sender?->name ?? 'someone'));
            $lines[] = '- '.$this->time($message->created_at)." · {$who}: ".$this->messageText($message->body, $message->trashed(), $message->attachments->count());
        }

        return implode("\n", $lines);
    }

    /** Their group chats, for finding a group's name in a question */
    public function groupChats(): Collection
    {
        if (! $this->seesChat()) {
            return collect();
        }

        return Conversation::query()->for($this->user)->where('type', Conversation::GROUP)->whereNotNull('name')->get(['id', 'name']);
    }

    private function messageText(?string $body, bool $deleted, int $attachments): string
    {
        if ($deleted) {
            return '(deleted message)';
        }
        $text = trim(preg_replace('/\s+/', ' ', (string) $body));
        $files = $attachments > 0 ? " [{$attachments} file(s)]" : '';

        return ($text === '' ? '(no text)' : '"'.Str::limit($text, self::TEXT).'"').$files;
    }

    // ---------------------------------------------------------------- company pages

    public function departments(): string
    {
        if (! $this->can('read-departments')) {
            return "Departments: this account can't open Departments. Your own department: ".($this->user->department?->name ?? 'none').'.';
        }

        $departments = Department::query()->visibleTo($this->user)
            ->with('organization:id,name')
            ->withCount(['users' => fn (Builder $q) => $this->onlyPeopleOf($q)])
            ->orderBy('name')->limit(30)->get();
        if ($departments->isEmpty()) {
            return 'Departments you can see: none.';
        }

        $lines = ["Departments you can see: {$departments->count()}."];
        foreach ($departments as $d) {
            $lines[] = '- '.$d->name.' · '.($d->status ?? 'active').' · '.$d->users_count.' people'
                .($d->organization_id === null ? ' · shared by all companies' : ($this->superAdmin ? ' · company '.$d->organization?->name : ''));
        }

        return implode("\n", $lines);
    }

    public function department(Department $department): string
    {
        $members = $department->users()->where(fn (Builder $q) => $this->onlyPeopleOf($q))->orderBy('name')->limit(self::PEOPLE)->pluck('name');

        return "Department {$department->name} · ".($department->status ?? 'active').' · its people you can see ('.$members->count().'): '
            .($members->isEmpty() ? 'none' : $members->implode(', ')).'.';
    }

    /** A department's people the person sees: their own company's (a super admin: everyone), as on Departments */
    private function onlyPeopleOf(Builder $users): Builder
    {
        if ($this->superAdmin) {
            return $users;
        }

        return $this->organization
            ? $users->where('users.organization_id', $this->organization->id)
            : $users->whereNull('users.organization_id');
    }

    public function visibleDepartments(): Collection
    {
        if (! $this->can('read-departments')) {
            return collect([$this->user->department])->filter();
        }

        return Department::query()->visibleTo($this->user)->get(['id', 'name', 'status', 'organization_id']);
    }

    public function roles(): string
    {
        if (! $this->can('read-roles')) {
            return "Roles: this account can't open Roles. Your own roles: ".($this->user->roles->pluck('name')->implode(', ') ?: 'none').'.';
        }

        $roles = Role::query()->visibleTo($this->user)
            ->with(['permissions' => fn ($q) => $q->inApp()->select('permissions.id', 'permissions.slug')])
            ->withCount('users')->orderBy('name')->limit(15)->get();
        if ($roles->isEmpty()) {
            return 'Roles you can see: none.';
        }

        $lines = ["Roles you can see: {$roles->count()}."];
        foreach ($roles as $role) {
            $lines[] = "- {$role->name} · {$role->users_count} people · can use: ".$this->rolePages($role, false);
        }

        return implode("\n", $lines);
    }

    public function role(Role $role): string
    {
        $role->loadMissing(['permissions' => fn ($q) => $q->inApp()->select('permissions.id', 'permissions.slug')]);
        $holders = $role->users()->where(fn (Builder $q) => $this->onlyPeopleOf($q))->orderBy('name')->limit(self::PEOPLE)->pluck('name');

        return "Role {$role->name}:\n- Access: ".$this->rolePages($role, true)
            ."\n- Held by (".$holders->count().'): '.($holders->isEmpty() ? 'nobody' : $holders->implode(', ')).'.';
    }

    /** "Chat, Projects (Read, Update)" from a role's page permissions */
    private function rolePages(Role $role, bool $withActions): string
    {
        if ($role->slug === Role::SUPER_ADMIN) {
            return 'every page and action (super admin)';
        }

        $slugs = $role->permissions->pluck('slug')->all();
        $pages = [];
        foreach (Permission::PAGES as $category => $page) {
            $held = [];
            foreach ($page['actions'] as $action => $label) {
                if (in_array("{$action}-{$category}", $slugs, true)) {
                    $held[] = $label;
                }
            }
            if ($held !== []) {
                $pages[] = $withActions && count($page['actions']) > 1 ? $page['label'].' ('.implode(', ', $held).')' : $page['label'];
            }
        }

        return $pages === [] ? 'no pages' : implode($withActions ? '; ' : ', ', $pages);
    }

    public function visibleRoles(): Collection
    {
        return $this->can('read-roles')
            ? Role::query()->visibleTo($this->user)->get(['id', 'name', 'slug', 'organization_id'])
            : collect();
    }

    public function recurring(): string
    {
        if (! $this->can('read-recurring-tasks', 'read-all-recurring-tasks')) {
            return "Recurring Tasks: this account can't open Recurring Tasks.";
        }

        $scope = fn () => RecurringTask::query()->visibleTo($this->user)->where(fn (Builder $q) => $q->whereNull('project_id')->orWhereHas('project'));
        $total = $scope()->count();
        if ($total === 0) {
            return 'Recurring tasks you can see: none.';
        }

        $rules = $scope()->with(['project:id,name', 'assignee:id,name', 'creator:id,name'])->withCount('tasks')
            ->orderByRaw("FIELD(status, 'active', 'paused', 'completed')")->orderBy('next_date')->orderBy('name')
            ->limit(self::LIST)->get();
        $lines = ["Recurring tasks you can see: {$total}."];
        foreach ($rules as $rule) {
            $frequency = $rule->frequency === 'weekly'
                ? 'weekly on '.implode(', ', array_map(fn (int $d) => self::WEEKDAYS[$d], $rule->repeatDays()))
                : $rule->frequency;
            $parts = ['"'.$this->name($rule->name).'"', $frequency, $rule->status];
            if ($rule->status === 'active' && $rule->next_date) {
                $parts[] = 'next copy '.$this->day($rule->next_date);
            }
            $parts[] = 'for '.($rule->assignee?->is($this->user) ? 'you' : ($rule->assignee?->name ?? 'nobody'));
            $parts[] = 'set up by '.($rule->creator?->is($this->user) ? 'you' : ($rule->creator?->name ?? 'unknown'));
            $parts[] = $rule->project ? 'project '.$rule->project->name : 'no project';
            $parts[] = "{$rule->tasks_count} copies so far";
            if ($rule->ends_on) {
                $parts[] = 'ends '.$this->day($rule->ends_on);
            }
            $lines[] = '- '.implode(' · ', $parts);
        }

        return implode("\n", $lines);
    }

    /** Their company; a super admin: every company, as on All Tasks */
    public function companies(): string
    {
        if (! $this->superAdmin) {
            if (! $this->organization) {
                return 'Your company: none (this account belongs to no company).';
            }
            $owner = $this->organization->owner()->value('name');

            return "Your company: {$this->organization->name}".($owner ? ", owned by {$owner}" : '')
                .($this->seesTeam() ? ', '.$this->organization->members()->count().' people' : '').'.';
        }

        $companies = Organization::query()->with('owner:id,name')->withCount(['members', 'projects'])->orderBy('name')->limit(20)->get();
        $counts = ProjectTask::query()
            ->leftJoin('projects', fn ($join) => $join->on('projects.id', '=', 'project_tasks.project_id')->whereNull('projects.deleted_at'))
            ->leftJoin('users', 'users.id', '=', 'project_tasks.assigned_to')
            ->where(fn ($q) => $q->whereNull('project_tasks.project_id')->orWhereNotNull('projects.id'))
            ->selectRaw('coalesce(projects.organization_id, users.organization_id) as company, count(*) as total')
            ->selectRaw("sum(case when project_tasks.status = 'completed' then 1 else 0 end) as completed")
            ->selectRaw("sum(case when project_tasks.status <> 'completed' and project_tasks.due_date < ? then 1 else 0 end) as overdue", [$this->today->toDateString()])
            ->groupBy('company')->toBase()->get()->keyBy('company');

        $lines = ['Companies (you are super admin): '.Organization::query()->count().'.'];
        foreach ($companies as $company) {
            $row = $counts->get($company->id);
            $total = (int) ($row->total ?? 0);
            $lines[] = "- {$company->name} · owner ".($company->owner?->name ?? 'none')." · {$company->members_count} people · {$company->projects_count} projects · tasks: "
                .($total - (int) ($row->completed ?? 0)).' open, '.((int) ($row->overdue ?? 0)).' overdue, '.((int) ($row->completed ?? 0)).' completed';
        }

        return implode("\n", $lines);
    }

    public function visibleProjects(): Collection
    {
        return $this->seesProjects() ? Project::query()->visibleTo($this->user)->get(['id', 'name', 'organization_id']) : collect();
    }

    // ---------------------------------------------------------------- dates and words

    private function isOverdue(ProjectTask $task): bool
    {
        return $task->status !== 'completed' && $task->due_date && $this->daysFromToday($task->due_date) < 0;
    }

    /** Days from the person's today to a date (negative: in the past) */
    private function daysFromToday(Carbon $date): int
    {
        $day = Carbon::createFromFormat('Y-m-d', $date->toDateString(), $this->timezone)->startOfDay();

        return (int) round($this->today->diffInDays($day, false));
    }

    private function due(ProjectTask $task): string
    {
        if (! $task->due_date) {
            return 'no due date';
        }
        if ($task->status === 'completed') {
            return 'was due '.$this->day($task->due_date);
        }

        $days = $this->daysFromToday($task->due_date);

        return match (true) {
            $days < 0 => 'overdue, was due '.$this->day($task->due_date).' ('.$this->days(-$days).' ago)',
            $days === 0 => 'due today ('.$this->day($task->due_date).')',
            $days === 1 => 'due tomorrow ('.$this->day($task->due_date).')',
            default => 'due '.$this->day($task->due_date).' (in '.$this->days($days).')',
        };
    }

    /** "Tue 24 Nov" (with the year when it isn't this year) */
    private function day(Carbon $date): string
    {
        $label = $date->format('D j M');

        return $date->year === $this->today->year ? $label : $label.' '.$date->year;
    }

    /** "Tue 24 Nov 14:05", in the person's timezone */
    private function time(Carbon $moment): string
    {
        $local = $moment->copy()->setTimezone($this->timezone);

        return $this->day($local).' '.$local->format('H:i');
    }

    private function days(int $days): string
    {
        return $days === 1 ? '1 day' : "{$days} days";
    }

    private function duration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return $minutes >= 60 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : "{$minutes} min";
    }

    private function name(string $name): string
    {
        return Str::limit(trim($name), 80);
    }
}
