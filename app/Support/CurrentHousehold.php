<?php

namespace App\Support;

use App\Models\Household;
use Illuminate\Http\Request;

class CurrentHousehold
{
    public static function get(Request $request): ?Household
    {
        $households = $request->user()->households();
        $current = (clone $households)->whereKey($request->session()->get('household_id'))->first();
        $current ??= $households->orderBy('households.name')->first();
        if ($current) {
            $request->session()->put('household_id', $current->id);
        }

        return $current;
    }
}
