<?php

namespace App\Support;

use App\Models\Household;
use App\Models\User;

class HouseholdPermissions
{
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
