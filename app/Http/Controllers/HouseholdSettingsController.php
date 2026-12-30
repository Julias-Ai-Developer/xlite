<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdSettingsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $households = $request->user()->households()->orderBy('name')->get(['households.id', 'households.name', 'households.currency']);
        $current = $households->firstWhere('id', $request->session()->get('household_id')) ?? $households->first();
        if ($current) {
            $request->session()->put('household_id', $current->id);
        } else {
            $request->session()->forget('household_id');
        }

        return Inertia::render('HouseholdSettings', [
            'households' => $households,
            'createdHouseholdCount' => Household::where('created_by', $request->user()->id)->count(),
            'currentHousehold' => $current,
            'members' => $current ? $current->users()->orderBy('name')->get(['users.id', 'users.name']) : [],
            'invitations' => $current && $current->pivot->role === 'owner' ? HouseholdInvitation::where('household_id', $current->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->get(['id', 'expires_at']) : [],
            'invitationLink' => $request->session()->get('invitation_link'),
        ]);
    }
}
