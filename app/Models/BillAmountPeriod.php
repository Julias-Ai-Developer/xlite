<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillAmountPeriod extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:0'];
    }
}
