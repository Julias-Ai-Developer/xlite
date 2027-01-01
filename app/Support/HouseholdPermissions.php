<?php

namespace App\Support;

use App\Models\Household;
use App\Models\User;

class HouseholdPermissions
{
    public const MODULES = [
        'dashboard' => 'Dashboard', 'expenses' => 'Expenses', 'items' => 'Expense items',
        'trash' => 'Trash', 'household' => 'Household settings',
    ];

    public const ACTION_MODULES = [
        'expense_create' => 'expenses', 'expense_edit' => 'expenses', 'expense_trash' => 'expenses',
        'expense_restore' => 'trash', 'item_create' => 'items', 'item_edit' => 'items', 'item_delete' => 'items',
    ];

    public static function newMemberModules(): array
    {
        return ['dashboard', 'expenses', 'items'];
    }

    public static function decodeModules(?string $modules): array
    {
        if ($modules === null) {
            return array_keys(self::MODULES);
        }
        $decoded = json_decode($modules, true);

        return is_array($decoded) ? array_values(array_intersect(array_keys(self::MODULES), $decoded)) : [];
    }

    public static function modulesForMember(?Household $household, User $user): array
    {
        if (! $household) {
            return [];
        }
        $membership = $household->users()->whereKey($user->id)->first();
        if (! $membership) {
            return [];
        }

        return $membership->pivot->role === 'owner' ? array_keys(self::MODULES) : self::decodeModules($membership->pivot->modules);
    }

    public static function can(?Household $household, User $user, string $action): bool
    {
        return in_array($action, self::forMember($household, $user), true)
            && in_array(self::ACTION_MODULES[$action] ?? '', self::modulesForMember($household, $user), true);
    }

    public const LABELS = [
        'expense_create' => 'Add expenses',
        'expense_edit' => 'Edit expenses',
        'expense_trash' => 'Move expenses to Trash',
        'expense_restore' => 'Restore expenses',
        'item_create' => 'Add expense items',
        'item_edit' => 'Rename expense items',
        'item_delete' => 'Delete unused expense items',
    ];

    /** @return list<string> */
    public static function defaults(): array
    {
        return array_keys(self::LABELS);
    }

    /** @return list<string> */
    public static function decode(?string $permissions): array
    {
        if ($permissions === null) {
            return self::defaults();
        }
        $decoded = json_decode($permissions, true);

        return is_array($decoded) ? array_values(array_intersect(self::defaults(), $decoded)) : [];
    }

    /** @return list<string> */
    public static function forMember(?Household $household, User $user): array
    {
        if (! $household) {
            return [];
        }
        $membership = $household->users()->whereKey($user->id)->first();
        if (! $membership) {
            return [];
        }

        return $membership->pivot->role === 'owner' ? self::defaults() : self::decode($membership->pivot->permissions);
    }
}
