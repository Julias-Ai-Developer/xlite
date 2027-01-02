<?php

namespace App\Support;

use App\Models\Household;
use App\Models\HouseholdRole;
use App\Models\User;

class HouseholdRoles
{
    /**
     * The caller must hold the household row lock.
     *
     * @param  list<string>  $modules
     * @param  list<string>  $permissions
     */
    public static function createForMember(Household $household, User $user, array $modules, array $permissions): HouseholdRole
    {
        $base = 'Member - '.mb_substr(trim($user->name) ?: 'Member', 0, 45).' ('.$user->id.')';
        $name = $base;
        $suffix = 2;
        while (HouseholdRole::where('household_id', $household->id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            $name = mb_substr($base, 0, 72).' '.($suffix++);
        }

        return HouseholdRole::create(['household_id' => $household->id, 'name' => $name, 'modules' => $modules, 'permissions' => $permissions]);
    }
}
