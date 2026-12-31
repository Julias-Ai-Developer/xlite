<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\User;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HouseholdMemberPermissionController extends Controller
{
    public function update(Request $request, Household $household, User $member): RedirectResponse
    {
        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(HouseholdPermissions::defaults())],
        ]);
        DB::transaction(function () use ($request, $household, $member, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
            abort_unless($household->users()->whereKey($member->id)->wherePivot('role', 'member')->exists(), 404);
            $household->users()->updateExistingPivot($member->id, ['permissions' => json_encode(array_values($data['permissions']))]);
        });

        return to_route('household.settings');
    }
}
