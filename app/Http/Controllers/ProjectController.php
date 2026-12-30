<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Project;
use App\Models\TaskAttachment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    private const ATTRIBUTES = ['organization_id' => 'organization'];

    /**
     * Paginated list for the All Projects page. `trashed=1` (super-admin only) lists deleted projects.
     * Like every project endpoint, anyone but a super admin only gets their own organization's projects
     * (Project::visibleTo; {project} in a URL is scoped the same way).
     */
    public function index(Request $request): JsonResponse
    {
        $trashed = $request->boolean('trashed') && $request->user()->hasRole('super-admin');
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');

        $projects = Project::with('organization:id,name')
            ->visibleTo($request->user())
            ->when($trashed, fn ($q) => $q->onlyTrashed())
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', "%{$search}%"))))
            ->when(in_array($status, Project::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($request->filled('organization_id'), fn ($q) => $q->where('organization_id', $request->integer('organization_id')))
            ->latest()
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 10), 1), 100));

        return response()->json($projects);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request), [], self::ATTRIBUTES);
        $data['status'] ??= 'pending';

        $project = Project::create($data);

        return response()->json($project->load('organization:id,name'), 201);
    }

    public function show(Project $project): JsonResponse
    {
        return response()->json($project->load('organization:id,name'));
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $data = $request->validate($this->rules($request, $project), [], self::ATTRIBUTES);
        $data['status'] ??= $project->status;

        $project->update($data);

        return response()->json($project->load('organization:id,name'));
    }

    public function destroy(Project $project): JsonResponse
    {
        $project->delete();

        return response()->json(['message' => 'Project deleted']);
    }

    public function restore(int $id): JsonResponse
    {
        $project = Project::onlyTrashed()->findOrFail($id);
        $project->restore();

        return response()->json($project->load('organization:id,name'));
    }

    public function forceDelete(int $id): JsonResponse
    {
        $project = Project::onlyTrashed()->findOrFail($id);
        $attachments = TaskAttachment::whereHas('task', fn ($task) => $task->where('project_id', $project->id))->get();
        $project->forceDelete();
        // The rows went with the project's tasks; this takes their files off the disk
        $attachments->each->delete();

        return response()->json(['message' => 'Project permanently deleted']);
    }

    /**
     * The project form's Organization picker: every organization for a super admin, only their own for
     * anyone else (the Organization page itself is super-admin only).
     */
    public function organizations(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(
            Organization::query()
                ->when(! $user->isSuperAdmin(), fn ($q) => $q->whereKey($user->organization_id))
                ->orderBy('name')
                ->get(['id', 'name'])
        );
    }

    /** Everything the Projects overview page shows. */
    public function overview(Request $request): JsonResponse
    {
        $today = Carbon::today();
        $since = $today->copy()->subDays(30);
        $projects = fn () => Project::visibleTo($request->user());

        $byStatus = $projects()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $newByStatus = $projects()->where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        $total = (int) $byStatus->sum();
        $completed = (int) ($byStatus['completed'] ?? 0);

        $recent = $projects()->with('organization:id,name')->latest()->orderByDesc('id')->limit(4)->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'status' => $p->status,
                'organization' => $p->organization?->name,
                'start_date' => $p->start_date?->toDateString(),
                'end_date' => $p->end_date?->toDateString(),
            ]);

        $milestones = $projects()->open()->whereDate('end_date', '>=', $today)
            ->orderBy('end_date')->orderBy('id')->limit(3)->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'title' => $p->name . ' – Deadline',
                'status' => $p->status,
                'date' => $p->end_date->toDateString(),
            ]);

        return response()->json([
            'counts' => [
                'total' => $total,
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'in_progress' => (int) ($byStatus['in_progress'] ?? 0),
                'on_hold' => (int) ($byStatus['on_hold'] ?? 0),
                'completed' => $completed,
                'overdue' => $projects()->overdue()->count(),
            ],
            // Projects added in the last 30 days, per bucket (the "+N" badges on the stat cards)
            'new_last_30_days' => [
                'total' => (int) $newByStatus->sum(),
                'in_progress' => (int) ($newByStatus['in_progress'] ?? 0),
                'completed' => (int) ($newByStatus['completed'] ?? 0),
                'overdue' => $projects()->overdue()->where('created_at', '>=', $since)->count(),
            ],
            'percent' => $total ? (int) round($completed / $total * 100) : 0,
            'recent' => $recent,
            'milestones' => $milestones,
            'deadlines_week' => $projects()->open()
                ->whereBetween('end_date', [$today->toDateString(), $today->copy()->addDays(7)->toDateString()])
                ->count(),
        ]);
    }

    /** Deadlines of every open project, split into overdue and upcoming (the Milestones page). */
    public function milestones(Request $request): JsonResponse
    {
        $today = Carbon::today();

        $rows = Project::with('organization:id,name')->visibleTo($request->user())->open()->whereNotNull('end_date')
            ->orderBy('end_date')->orderBy('id')->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'status' => $p->status,
                'organization' => $p->organization?->name,
                'end_date' => $p->end_date->toDateString(),
                'overdue' => $p->end_date->lt($today),
            ]);

        [$overdue, $upcoming] = $rows->partition(fn ($row) => $row['overdue']);

        return response()->json([
            // Most overdue first is the order they're due in; the closest upcoming deadline comes first
            'overdue' => $overdue->values(),
            'upcoming' => $upcoming->values(),
        ]);
    }

    private function rules(Request $request, ?Project $project = null): array
    {
        // A super admin may pick any organization, anyone else only their own (as the picker offers).
        // An existing project may keep the organization it already has.
        $user = $request->user();
        $organization = $user->isSuperAdmin() ? Rule::exists('organizations', 'id') : Rule::in(array_filter([$user->organization_id]));
        if ($project?->organization_id !== null && (int) $request->input('organization_id') === (int) $project->organization_id) {
            $organization = Rule::exists('organizations', 'id');
        }

        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in(Project::STATUSES)],
            'organization_id' => ['required', 'integer', $organization],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }
}
