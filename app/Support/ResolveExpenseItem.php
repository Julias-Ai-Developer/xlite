<?php

namespace App\Support;

use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ResolveExpenseItem
{
    /** @param array<string, mixed> $data */
    public static function fromInput(Household $household, User $user, array $data): ExpenseItem
    {
        if (! empty($data['expense_item_id'])) {
            $item = ExpenseItem::where('household_id', $household->id)->whereKey($data['expense_item_id'])->lockForUpdate()->firstOrFail();
            abort_unless(HouseholdPermissions::canAccessItem($household, $user, $item->id), 404);

            return $item;
        }
        $name = trim($data['expense_item_name'] ?? '');
        if ($name === '') {
            throw ValidationException::withMessages(['expense_item_name' => 'Select or enter an expense item.']);
        }
        $item = ExpenseItem::where('household_id', $household->id)->where('name_key', mb_strtolower($name))->lockForUpdate()->first();
        if ($item) {
            abort_unless(HouseholdPermissions::canAccessItem($household, $user, $item->id), 404);

            return $item;
        }
        abort_unless(HouseholdPermissions::allowedItems($household, $user) === null && HouseholdPermissions::can($household, $user, 'item_create'), 403);

        return ExpenseItem::create(['household_id' => $household->id, 'name' => $name, 'name_key' => mb_strtolower($name), 'default_type' => 'occasional']);
    }
}
