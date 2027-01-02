<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property string $amount */
#[Fillable(['household_id', 'expense_item_id', 'category_id', 'payer_id', 'created_by', 'amount', 'currency', 'expense_date', 'description', 'notes', 'expense_type'])]
class Expense extends Model
{
    use SoftDeletes;

    protected $appends = ['item_name'];

    public function getItemNameAttribute(): string
    {
        return trim((string) $this->description) !== '' ? $this->description : ($this->category->name ?? 'Unnamed expense');
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:0'];
    }

    /** @return HasMany<BillPaymentAllocation, $this> */
    public function billAllocations(): HasMany
    {
        return $this->hasMany(BillPaymentAllocation::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    /** @return BelongsTo<ExpenseItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }
}
