<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property string $role
 * @property string|null $permissions
 */
class HouseholdMembership extends Pivot
{
    protected function casts(): array
    {
        return ['household_role_id' => 'integer'];
    }
}
