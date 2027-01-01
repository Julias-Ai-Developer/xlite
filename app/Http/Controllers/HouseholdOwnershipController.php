<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Support\HouseholdPermissions;
use App\Support\HouseholdRoles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HouseholdOwnershipController extends Controller
{
    public function transfer(Request $request, Household $household): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        DB::transaction(function () use ($request, $household, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            if ((int) $data['user_id'] === $request->user()->id || ! $household->users()->whereKey($data['user_id'])->wherePivot('role', 'member')->exists()) {
                throw ValidationException::withMessages(['user_id' => 'Choose an existing member of this household.']);
            }
            $role = HouseholdRoles::createForMember($household, $request->user(), array_keys(HouseholdPermissions::MODULES), HouseholdPermissions::defaults());
            $household->users()->updateExistingPivot($request->user()->id, ['role' => 'member', 'permissions' => json_encode(HouseholdPermissions::defaults()), 'modules' => json_encode(array_keys(HouseholdPermissions::MODULES)), 'household_role_id' => $role->id, 'allowed_item_ids' => null]);
            $household->users()->updateExistingPivot($data['user_id'], ['role' => 'owner', 'household_role_id' => null, 'allowed_item_ids' => null]);
        });

        return to_route($request->input('return_to') === 'people' ? 'dashboard' : 'household.settings');
    }
}
