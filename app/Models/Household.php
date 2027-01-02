<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** @property HouseholdMembership $pivot */
#[Fillable(['name', 'currency', 'created_by'])]
class Household extends Model
{
    /** @return BelongsToMany<User, $this, HouseholdMembership> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(HouseholdMembership::class)->withPivot('role', 'permissions', 'modules', 'household_role_id', 'allowed_item_ids')->withTimestamps();
    }
}
