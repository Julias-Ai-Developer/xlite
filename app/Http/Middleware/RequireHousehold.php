<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireHousehold
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->households()->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Create or join a household to continue.'], 403);
            }

            return to_route($request->user()?->is_system_admin ? 'admin.households.index' : 'household.settings');
        }

        return $next($request);
    }
}
