<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyBill extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['expected_amount' => 'decimal:0'];
    }

    /** @return HasMany<BillAmountPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(BillAmountPeriod::class)->orderBy('effective_month');
    }

    /** @return BelongsTo<ExpenseItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }
}
