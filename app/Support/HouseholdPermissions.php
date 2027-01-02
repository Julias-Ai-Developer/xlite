<?php

namespace App\Support;

use App\Models\Household;
use App\Models\HouseholdRole;
use App\Models\User;

class HouseholdPermissions
{
    public const MODULES = [
        'dashboard' => 'Dashboard', 'expenses' => 'Expenses', 'items' => 'Expense items',
        'bills' => 'Monthly bills', 'shopping' => 'Shopping list', 'trash' => 'Trash', 'household' => 'Household settings',
    ];

    public const ACTION_MODULES = [
        'expense_create' => 'expenses', 'expense_edit' => 'expenses', 'expense_trash' => 'expenses',
        'bill_pay' => 'bills', 'shopping_manage' => 'shopping', 'shopping_buy' => 'shopping',
        'expense_restore' => 'trash', 'item_create' => 'items', 'item_edit' => 'items', 'item_delete' => 'items',
    ];

    /** @return list<string> */
    public static function newMemberModules(): array
    {
        return ['dashboard', 'expenses', 'items'];
    }

    /** @return list<string> */
    public static function decodeModules(?string $modules): array
    {
        if ($modules === null) {
            return array_keys(self::MODULES);
        }
        $decoded = json_decode($modules, true);

        return is_array($decoded) ? array_values(array_intersect(array_keys(self::MODULES), $decoded)) : [];
    }

    /** @return list<string> */
    public static function modulesForMember(?Household $household, User $user): array
    {
        if (! $household) {
            return [];
        }
        $membership = $household->users()->whereKey($user->id)->first();
        if (! $membership) {
            return [];
        }

        if ($membership->pivot->role === 'owner') {
            return array_keys(self::MODULES);
        }
        if ($membership->pivot->household_role_id) {
            $role = HouseholdRole::where('household_id', $household->id)->whereKey($membership->pivot->household_role_id)->first();

            return $role ? array_values(array_intersect(array_keys(self::MODULES), $role->modules)) : [];
        }

        return self::decodeModules($membership->pivot->modules);
    }

    public static function can(?Household $household, User $user, string $action): bool
    {
        return in_array($action, self::forMember($household, $user), true)
            && in_array(self::ACTION_MODULES[$action] ?? '', self::modulesForMember($household, $user), true);
    }

    public const LABELS = [
        'bill_pay' => 'Pay monthly bills',
        'shopping_manage' => 'Manage shopping list',
        'shopping_buy' => 'Mark shopping as bought',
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

        if ($membership->pivot->role === 'owner') {
            return self::defaults();
        }
        if ($membership->pivot->household_role_id) {
            $role = HouseholdRole::where('household_id', $household->id)->whereKey($membership->pivot->household_role_id)->first();

            return $role ? array_values(array_intersect(self::defaults(), $role->permissions)) : [];
        }

        return self::decode($membership->pivot->permissions);
    }

    /** Null means all items, an empty list means none. */
    /** @return list<int>|null */
    public static function allowedItems(?Household $household, User $user): ?array
    {
        if (! $household) {
            return [];
        }
        $membership = $household->users()->whereKey($user->id)->first();
        if (! $membership) {
            return [];
        }

        return self::decodeAllowedItems($membership->pivot->role, $membership->pivot->allowed_item_ids);
    }

    /** @return list<int>|null */
    public static function decodeAllowedItems(string $role, ?string $allowedItemIds): ?array
    {
        if ($role === 'owner' || $allowedItemIds === null) {
            return null;
        }
        $ids = json_decode($allowedItemIds, true);

        return is_array($ids) ? array_values(array_filter($ids, fn ($id) => is_int($id) && $id > 0)) : [];
    }

    public static function canAccessItem(?Household $household, User $user, ?int $itemId): bool
    {
        $ids = self::allowedItems($household, $user);

        return $ids === null || ($itemId !== null && in_array($itemId, $ids, true));
    }
}
