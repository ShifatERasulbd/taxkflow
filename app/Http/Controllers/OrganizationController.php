<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationRequest;
use App\Models\Organization;
use App\Services\AccountUpdatedEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $organizations = Organization::query()
            ->when(! $user->isSuperAdmin(), function ($query) use ($user): void {
                $query->where(function ($q) use ($user): void {
                    $q->where('owner_id', $user->id)
                        ->orWhere('id', $user->organization_id);
                });
            })
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Organization $organization) => $this->withAbilities($request, $organization));

        return response()->json($organizations);
    }

    public function show(Request $request, Organization $organization): JsonResponse
    {
        $this->authorizeAccess($request, $organization);

        return response()->json($this->withAbilities($request, $organization));
    }

    public function store(OrganizationRequest $request): JsonResponse
    {
        $organization = new Organization($request->validated());
        $organization->owner_id = $request->user()->id;
        $organization->save();

        return response()->json($this->withAbilities($request, $organization), 201);
    }

    public function update(OrganizationRequest $request, Organization $organization): JsonResponse
    {
        $this->authorizeManage($request, $organization);

        $organization->update($request->validated());

        return response()->json($this->withAbilities($request, $organization));
    }

    public function destroy(Request $request, Organization $organization, AccountUpdatedEmail $updatedEmail): Response
    {
        $this->authorizeManage($request, $organization);

        $before = $updatedEmail->snapshots($organization->members()->pluck('id'));
        $organization->delete();
        $updatedEmail->queueChanges($before, $request->user());

        return response()->noContent();
    }

    public function details(Request $request, Organization $organization): JsonResponse
    {
        $this->authorizeAccess($request, $organization);

        $organization->load([
            'owner:id,name,email',
            'members' => fn ($query) => $query
                ->select('id', 'name', 'email', 'organization_id')
                ->with('roles:id,name')
                ->orderBy('name'),
        ]);

        return response()->json($this->withAbilities($request, $organization));
    }

    public function changeOwner(Request $request, Organization $organization, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $this->authorizeManage($request, $organization);

        $data = $request->validate([
            'owner_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('organization_id', $organization->id),
            ],
        ]);

        $before = $updatedEmail->snapshots([$organization->owner_id, $data['owner_id']]);
        $organization->owner_id = $data['owner_id'];
        $organization->save();
        $updatedEmail->queueChanges($before, $request->user());

        return response()->json($this->withAbilities($request, $organization->load('owner:id,name,email')));
    }

    /** Super admin or the owner may edit/delete/change owner. */
    private function canManage(Request $request, Organization $organization): bool
    {
        $user = $request->user();

        return $user->isSuperAdmin() || $organization->isOwnedBy($user);
    }

    private function authorizeManage(Request $request, Organization $organization): void
    {
        abort_unless($this->canManage($request, $organization), 403, 'Forbidden');
    }

    /** Super admin, the owner, or a member of the organization may view it. */
    private function authorizeAccess(Request $request, Organization $organization): void
    {
        $user = $request->user();

        abort_unless(
            $user->isSuperAdmin()
                || $organization->isOwnedBy($user)
                || (int) $user->organization_id === (int) $organization->id,
            403,
            'Forbidden'
        );
    }

    private function withAbilities(Request $request, Organization $organization): Organization
    {
        $organization->setAttribute('can_manage', $this->canManage($request, $organization));

        return $organization;
    }
}