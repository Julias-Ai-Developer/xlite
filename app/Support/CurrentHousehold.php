<?php

namespace App\Support;

use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CurrentHousehold
{
    public static function verifyTarget(Request $request, Household $household): void
    {
        $id = $request->input('household_id');
        if (($id === null && $request->user()->households()->count() > 1) || ($id !== null && (! is_numeric($id) || (int) $id !== $household->id))) {
            throw ValidationException::withMessages(['household_id' => 'Your selected household changed. Reload the page and try again.']);
        }
    }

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
