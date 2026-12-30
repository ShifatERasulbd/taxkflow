<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\CompanyNotRegistered;
use App\Services\AccountEmail;
use App\Services\CompanySignup;
use App\Services\OnlineTimeTracker;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /**
     * Self sign-up from the guest register page. It registers the person's company too: a company that
     * isn't in the app yet is created with them as its owner and admin (CompanySignup gives them the
     * Admin role); one that is already registered is refused, since its admin adds its people on My Team.
     * The new account is emailed its login details (AccountEmail), signs straight in, gets the same
     * profile shape as /api/user, and goes on to the profile step, which asks where they are and how big
     * the company is.
     */
    public function register(Request $request, CompanySignup $companies, AccountEmail $accountEmail): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'company_name' => [
                'required', 'string', 'max:150',
                new CompanyNotRegistered(hint: "Ask your company's admin to add you from My Team."),
            ],
        ], [], [
            'company_name' => 'company name',
        ]);

        $user = DB::transaction(function () use ($validated, $companies): User {
            $user = User::query()->create(Arr::only($validated, ['name', 'email', 'password']));
            $companies->register($user, $validated['company_name']);

            return $user;
        });

        $emailed = $accountEmail->send($user, $validated['password']);

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Registration successful.',
            'user' => $user->toProfileArray(),
            'login_details_emailed' => $emailed,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], 422)->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'Login successful.',
            'user' => $request->user(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function logout(Request $request, OnlineTimeTracker $onlineTime): JsonResponse
    {
        // Count the online time up to now; the next login starts a new session
        $onlineTime->end($request->user());

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
