<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Household;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MultipleHouseholdsController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/MultipleHouseholds', [
            'households' => $request->user()->households()->orderBy('name')->get(['households.id', 'households.name']),
            'enabled' => (bool) $request->user()->multiple_households_enabled,
            'createdHouseholdCount' => Household::where('created_by', $request->user()->id)->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $data) {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $user->forceFill(['multiple_households_enabled' => $data['enabled']])->save();
        });

        return to_route('multiple-households.edit');
    }
}
