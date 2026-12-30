<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OnlineTimeTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Online time per day: the signed-in user's own (Task Overview → Online Time), any user's for a super admin,
 * and a company's users for whoever may open its My Team (TeamController::onlineTime).
 */
class OnlineTimeController extends Controller
{
    public function __construct(private readonly OnlineTimeTracker $tracker)
    {
    }

    /** ?tz=<browser timezone>&days=7 */
    public function index(Request $request): JsonResponse
    {
        $input = $this->input($request);

        return response()->json($this->tracker->summary($request->user(), $input['tz'] ?? null, (int) ($input['days'] ?? 7)));
    }

    /** Sent by the app every minute while the user is using it; answers with the same summary as index */
    public function heartbeat(Request $request): JsonResponse
    {
        $input = $this->input($request);
        $this->tracker->heartbeat($request->user(), $input['tz'] ?? null);

        return response()->json($this->tracker->summary($request->user(), $input['tz'] ?? null, (int) ($input['days'] ?? 7)));
    }

    /**
     * Super admin (All Tasks / Organization → a worker): one user's online time per day with each login session.
     * Days are the worker's own days (their latest session's timezone); ?tz= is only the fallback.
     */
    public function forUser(Request $request, User $user): JsonResponse
    {
        $input = $this->input($request);
        $timezone = $this->tracker->timezoneOf($user, $input['tz'] ?? null);

        return response()->json($this->tracker->summary($user, $timezone, (int) ($input['days'] ?? 7), true));
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'tz' => ['nullable', 'string', 'max:64'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);
    }
}
