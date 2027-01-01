<?php

namespace App\Http\Responses;

use App\Support\HouseholdLanding;
use Laravel\Fortify\Contracts\LoginResponse as Contract;

class LoginResponse implements Contract
{
    public function toResponse($request)
    {
        return $request->wantsJson() ? response()->json(['two_factor' => false]) : redirect()->intended(route(HouseholdLanding::route($request), absolute: false));
    }
}
