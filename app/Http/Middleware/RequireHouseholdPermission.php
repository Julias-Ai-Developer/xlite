<?php

namespace App\Http\Middleware;

use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireHouseholdPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $household = CurrentHousehold::get($request);
        abort_unless(in_array($permission, HouseholdPermissions::forMember($household, $request->user()), true), 403, 'You do not have permission for this action.');

        return $next($request);
    }
}
