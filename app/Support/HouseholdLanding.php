<?php

namespace App\Support;

use Illuminate\Http\Request;

class HouseholdLanding
{
    public static function route(Request $request): string
    {
        $household = CurrentHousehold::get($request);
        if (! $household) {
            return 'dashboard';
        }
        $modules = HouseholdPermissions::modulesForMember($household, $request->user());
        foreach (['dashboard' => 'dashboard', 'expenses' => 'expenses.index', 'items' => 'items.index', 'bills' => 'bills.index', 'shopping' => 'shopping.index', 'trash' => 'trash.index', 'household' => 'household.settings'] as $module => $route) {
            if (in_array($module, $modules, true)) {
                return $route;
            }
        }

        return 'profile.edit';
    }
}
