<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['household_id', 'name', 'name_key', 'default_type'])]
class ExpenseItem extends Model
{
    /** @return HasOne<MonthlyBill, $this> */
    public function monthlyBill(): HasOne
    {
        return $this->hasOne(MonthlyBill::class);
    }
}
