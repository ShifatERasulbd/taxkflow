<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets the request through when the user holds ANY of the listed permission slugs (a super admin
 * always passes, see User::hasPermission). Use it where the CRUD-by-HTTP-method mapping of
 * resource.permission doesn't fit, e.g. a page that only has "View", or an endpoint two pages share:
 *
 *     ->middleware('permission:read-overview,read-calendar')
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return $next($request);
            }
        }

        return response()->json([
            'message' => 'You do not have permission to perform this action.',
            'permission' => implode('|', $permissions),
        ], 403);
    }
}
