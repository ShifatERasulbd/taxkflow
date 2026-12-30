<?php

namespace App\Http\Controllers;

use App\Rules\CompanyNotRegistered;
use App\Services\AccountUpdatedEmail;
use App\Services\CompanySignup;
use App\Support\ProfileOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    /**
     * The "complete your profile" step that follows sign-up: where the user is based, and the name and
     * size of the company they registered with (AuthController::register), which its owner may still
     * rename here, though not to a company that is already registered. The first save stamps
     * profile_completed_at, which stops the app sending them back here. An account made before
     * companies were named on sign-up has none yet: its first save registers the company (CompanySignup
     * makes them its owner and admin). Users added to a company on My Team can't rename it, so they
     * only send their location.
     */
    public function update(Request $request, CompanySignup $companies, AccountUpdatedEmail $updatedEmail): JsonResponse
    {
        $user = $request->user();
        $isMember = $user->organization_id !== null && ! $user->ownsOrganization();

        $rules = [
            'country_code' => ['required', 'string', Rule::in(ProfileOptions::countryCodes())],
            'state' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
        ];

        if (! $isMember) {
            $rules += [
                // Its own company may keep its name; anyone else's is taken
                'company_name' => ['required', 'string', 'max:150', new CompanyNotRegistered($user->organization_id)],
                'company_size' => ['required', 'string', Rule::in(ProfileOptions::companySizes())],
            ];
        }

        $validated = $request->validate($rules, [
            'country_code.required' => 'Please choose your country.',
            'country_code.in' => 'Please choose a country from the list.',
            'company_size.required' => 'Please choose your company size.',
            'company_size.in' => 'Please choose a company size from the list.',
        ], [
            'state' => 'state / province',
            'company_name' => 'company name',
        ]);

        // Not for the sign-up step: they were just emailed their login details
        $before = $user->profile_completed_at ? $updatedEmail->snapshots([$user->id]) : [];
        DB::transaction(function () use ($user, $validated, $isMember, $companies): void {
            if (! $isMember) {
                if ($user->organization) {
                    $user->organization->update(['name' => $validated['company_name'], 'size' => $validated['company_size']]);
                } else {
                    $companies->register($user, $validated['company_name'], $validated['company_size']);
                }
            }

            $user->fill(Arr::only($validated, ['country_code', 'state', 'city']));
            $user->profile_completed_at ??= now();
            $user->save();
        });

        $updatedEmail->queueChanges($before, $user);

        return response()->json([
            'message' => 'Profile completed.',
            'user' => $user->toProfileArray(),
        ]);
    }
}
