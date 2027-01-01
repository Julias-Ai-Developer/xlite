<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdInvitationController extends Controller
{
    public function store(Request $request, Household $household): RedirectResponse
    {
        $token = Str::random(64);
        DB::transaction(function () use ($request, $household, $token) {
            Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($request, $household);
            HouseholdInvitation::create([
                'household_id' => $household->id,
                'created_by' => $request->user()->id,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
        });
        $request->session()->flash('invitation_link', route('invitations.show', $token));

        return to_route('household.settings');
    }

    public function revoke(Request $request, Household $household, HouseholdInvitation $invitation): RedirectResponse
    {
        DB::transaction(function () use ($request, $household, $invitation) {
            Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->authorizeOwner($request, $household);
            abort_unless($invitation->household_id === $household->id, 404);
            $invitation = HouseholdInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if ($invitation->isValid()) {
                $invitation->forceFill(['revoked_at' => now()])->save();
            }
        });

        return to_route('household.settings');
    }

    public function show(Request $request, string $token): Response
    {
        $invitation = HouseholdInvitation::with('household')->where('token_hash', hash('sha256', $token))->first();
        if ($invitation?->isValid() && ! $request->user()) {
            $request->session()->put('url.intended', route('invitations.show', $token));
        }

        return Inertia::render('Invitation', [
            'valid' => (bool) ($invitation?->isValid()),
            'householdName' => $invitation?->isValid() ? $invitation->household->name : null,
            'token' => $invitation?->isValid() ? $token : null,
            'authenticated' => (bool) $request->user(),
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = HouseholdInvitation::where('token_hash', hash('sha256', $token))->first();
        if (! $invitation) {
            return to_route('invitations.show', $token);
        }
        $accepted = DB::transaction(function () use ($request, $invitation) {
            $household = Household::whereKey($invitation->household_id)->lockForUpdate()->first();
            $invitation = HouseholdInvitation::whereKey($invitation->id)->lockForUpdate()->first();
            if (! $household || ! $invitation || ! $invitation->isValid()) {
                return false;
            }
            if ($household->users()->whereKey($request->user()->id)->exists()) {
                return false;
            }
            $household->users()->attach($request->user()->id, ['role' => 'member', 'permissions' => json_encode(HouseholdPermissions::defaults()), 'modules' => json_encode(HouseholdPermissions::newMemberModules())]);
            $invitation->forceFill(['used_at' => now()])->save();
            $request->session()->put('household_id', $household->id);

            return true;
        });
        if (! $accepted) {
            return to_route('invitations.show', $token)->withErrors(['invitation' => 'This invitation is unavailable, or you already belong to this household.']);
        }

        return to_route('dashboard');
    }

    private function authorizeOwner(Request $request, Household $household): void
    {
        abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
    }
}
