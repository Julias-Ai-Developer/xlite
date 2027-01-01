<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\User;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HouseholdMemberPermissionController extends Controller
{
    public function update(Request $request, Household $household, User $member): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(HouseholdPermissions::defaults())],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['required', 'string', 'distinct', Rule::in(array_keys(HouseholdPermissions::MODULES))],
        ]);
        DB::transaction(function () use ($request, $household, $member, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            abort_unless($household->users()->whereKey($member->id)->wherePivot('role', 'member')->exists(), 404);
            if ($household->users()->whereKey($member->id)->first()->pivot->household_role_id !== null) {
                throw ValidationException::withMessages(['permissions' => 'Edit the assigned role to change permissions.']);
            }
            $changes = ['permissions' => json_encode(array_values($data['permissions']))];
            if (array_key_exists('modules', $data)) {
                $changes['modules'] = json_encode(array_values($data['modules']));
            }
            $household->users()->updateExistingPivot($member->id, $changes);
        });

        return to_route('household.settings');
    }
}
