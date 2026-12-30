<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['household_id', 'name', 'name_key'])]
class ExpenseItem extends Model {}
