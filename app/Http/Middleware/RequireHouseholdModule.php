<?php

namespace App\Http\Middleware;

use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireHouseholdModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $household = CurrentHousehold::get($request);
        if (! $household && $module === 'household') {
            return $next($request);
        }
        abort_unless(in_array($module, HouseholdPermissions::modulesForMember($household, $request->user()), true), 403, 'You do not have access to this module.');

        return $next($request);
    }
}
