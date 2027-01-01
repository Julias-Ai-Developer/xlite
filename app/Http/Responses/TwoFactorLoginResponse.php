<?php

namespace App\Http\Responses;

use App\Support\HouseholdLanding;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as Contract;

class TwoFactorLoginResponse implements Contract
{
    public function toResponse($request)
    {
        return $request->wantsJson() ? response()->json('', 204) : redirect()->intended(route(HouseholdLanding::route($request), absolute: false));
    }
}
