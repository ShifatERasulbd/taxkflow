<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateTimingRequest;
use App\Models\UpdateTiming;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Update Timing CRUD. Each timing belongs to a company, so every company can have its own: a company's
 * people see and manage only theirs (the routes need the update-timings permissions, given on Roles),
 * and theirs are always made for their own company. A super admin sees every company's and picks the
 * company of each (none = the default for companies without their own).
 */
class UpdateTimingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            UpdateTiming::query()->visibleTo($request->user())->with('organization:id,name')->orderBy('id', 'desc')->get()
        );
    }

    public function show(Request $request, UpdateTiming $updateTiming): JsonResponse
    {
        $this->ensureVisible($request->user(), $updateTiming);

        return response()->json($updateTiming->load('organization:id,name'));
    }

    public function store(UpdateTimingRequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! $request->user()->isSuperAdmin()) {
            $data['organization_id'] = $request->user()->organization_id;
        }

        $updateTiming = UpdateTiming::create($data)->fresh();

        return response()->json($updateTiming->load('organization:id,name'), 201);
    }

    public function update(UpdateTimingRequest $request, UpdateTiming $updateTiming): JsonResponse
    {
        $this->ensureVisible($request->user(), $updateTiming);

        // organization_id is only in there for a super admin who sent it
        $updateTiming->update($request->validated());

        return response()->json($updateTiming->fresh()->load('organization:id,name'));
    }

    public function destroy(Request $request, UpdateTiming $updateTiming): Response
    {
        $this->ensureVisible($request->user(), $updateTiming);

        $updateTiming->delete();

        return response()->noContent();
    }

    /** Another company's timing is a 404, so ids can't be probed */
    private function ensureVisible(User $actor, UpdateTiming $updateTiming): void
    {
        abort_unless(UpdateTiming::query()->visibleTo($actor)->whereKey($updateTiming->id)->exists(), 404);
    }
}
