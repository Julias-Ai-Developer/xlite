<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $role
 * @property string|null $permissions
 * @property string|null $modules
 * @property int|null $household_role_id
 * @property string|null $allowed_item_ids
 */
class HouseholdMembership extends Pivot
{
    protected function casts(): array
    {
        return ['household_role_id' => 'integer'];
    }
}
