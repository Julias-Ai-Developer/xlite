<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** @property Carbon $expires_at */
#[Fillable(['household_id', 'created_by', 'token_hash', 'expires_at', 'household_role_id', 'allowed_item_ids'])]
class HouseholdInvitation extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    public function isValid(): bool
    {
        return ! $this->used_at && ! $this->revoked_at && $this->expires_at->isFuture();
    }
}
