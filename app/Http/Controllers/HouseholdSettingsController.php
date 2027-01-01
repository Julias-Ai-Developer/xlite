<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Support\HouseholdPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $members = $current ? $current->users()->orderBy('name')->get(['users.id', 'users.name']) : collect();
        $isOwner = $current && $current->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists();

        return Inertia::render('HouseholdSettings', [
            'households' => $households,
            'createdHouseholdCount' => Household::where('created_by', $request->user()->id)->count(),
            'currentHousehold' => $current,
            'permissionOptions' => HouseholdPermissions::LABELS,
            'moduleOptions' => HouseholdPermissions::MODULES,
            'members' => $members,
            'memberPermissions' => $isOwner
                ? DB::table('household_user')->where('household_id', $current->id)->where('role', 'member')->pluck('permissions', 'user_id')->map(fn ($permissions) => HouseholdPermissions::decode($permissions))
                : [],
            'memberModules' => $isOwner
                ? DB::table('household_user')->where('household_id', $current->id)->where('role', 'member')->pluck('modules', 'user_id')->map(fn ($modules) => HouseholdPermissions::decodeModules($modules))
                : [],
            'invitations' => $isOwner ? HouseholdInvitation::where('household_id', $current->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->get(['id', 'expires_at']) : [],
            'invitationLink' => $request->session()->get('invitation_link'),
        ]);
    }
}
