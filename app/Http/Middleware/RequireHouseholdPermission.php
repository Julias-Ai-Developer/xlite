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
        abort_unless(HouseholdPermissions::can($household, $request->user(), $permission), 403, 'You do not have permission for this action.');

        return $next($request);
    }
}
