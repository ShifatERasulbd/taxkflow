<?php

namespace App\Http\Controllers;

use App\Models\UpdateTiming;
use App\Models\User;
use App\Services\WorkUpdateSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Work updates at the company's Update Timing (WorkUpdateSchedule): the signed-in user's prompt (status / store),
 * and a person's updates for whoever may look at them (My Team: TeamController::updates; super admin: forUser).
 */
class WorkUpdateController extends Controller
{
    public function __construct(private readonly WorkUpdateSchedule $schedule)
    {
    }

    /** Asked by the app (WorkUpdatePrompt) when it opens, every minute, and when the next update falls due */
    public function status(Request $request): JsonResponse
    {
        return response()->json($this->schedule->status($request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(UpdateTiming::forUser($user), 403, "Your company doesn't ask you for updates.");

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            // Optional: one of their own tasks
            'task_id' => ['nullable', 'integer', Rule::exists('project_tasks', 'id')->where('assigned_to', $user->id)],
        ], [
            'body.required' => 'Write what you have worked on.',
            'task_id.exists' => 'Pick one of your own tasks.',
        ]);

        return response()->json($this->schedule->give($user, trim($data['body']), $data['task_id'] ?? null), 201);
    }

    /** Super admin (All Tasks / Organization → a worker): one person's updates. ?days=7&tz= */
    public function forUser(Request $request, User $user): JsonResponse
    {
        return response()->json($this->history($request, $user));
    }

    /** ?days=7 (1–90) &tz= (fallback only: days are the person's own, as their online time) */
    public function history(Request $request, User $user): array
    {
        $input = $request->validate([
            'tz' => ['nullable', 'string', 'max:64'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        return $this->schedule->history($user, (int) ($input['days'] ?? 7), $input['tz'] ?? null);
    }
}
