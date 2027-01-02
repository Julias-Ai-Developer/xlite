<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property list<string> $modules
 * @property list<string> $permissions
 */
#[Fillable(['household_id', 'name', 'modules', 'permissions'])]
class HouseholdRole extends Model
{
    protected function casts(): array
    {
        return ['modules' => 'array', 'permissions' => 'array'];
    }
}
