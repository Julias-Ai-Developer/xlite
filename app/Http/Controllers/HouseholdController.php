<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\User;
use App\Support\HouseholdLanding;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HouseholdController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);

        $household = DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $createdCount = Household::where('created_by', $user->id)->count();
            if ($createdCount >= 2) {
                throw ValidationException::withMessages(['name' => 'You can create up to two households.']);
            }
            if ($createdCount >= 1 && ! $user->multiple_households_enabled) {
                throw ValidationException::withMessages(['name' => 'Enable multiple households in settings before creating another household.']);
            }
            $household = Household::create(['name' => $data['name'], 'currency' => 'UGX', 'created_by' => $user->id]);
            $household->users()->attach($request->user()->id, ['role' => 'owner']);

            return $household;
        });

        $request->session()->put('household_id', $household->id);

        return to_route($request->input('return_to') === 'multiple' ? 'multiple-households.edit' : 'household.settings');
    }

    public function leave(Request $request, Household $household): RedirectResponse
    {
        DB::transaction(function () use ($request, $household) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $membership = $household->users()->whereKey($request->user()->id)->first();
            abort_unless($membership !== null, 404);
            if ($membership->pivot->role === 'owner') {
                throw ValidationException::withMessages(['household' => 'Transfer ownership to an existing member before leaving.']);
            }
            $household->users()->detach($request->user()->id);
        });
        if ((int) $request->session()->get('household_id') === $household->id) {
            $request->session()->forget('household_id');
        }

        return to_route('multiple-households.edit');
    }

    public function select(Request $request, Household $household): RedirectResponse
    {
        abort_unless($request->user()->households()->whereKey($household->id)->exists(), 403);
        $request->session()->put('household_id', $household->id);

        $modules = HouseholdPermissions::modulesForMember($household, $request->user());
        if ($request->input('return_to') === 'settings' && in_array('household', $modules, true)) {
            return to_route('household.settings');
        }

        return to_route(HouseholdLanding::route($request));
    }
}
