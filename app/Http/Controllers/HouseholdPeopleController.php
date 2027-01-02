<?php

namespace App\Http\Controllers;

use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdRole;
use App\Models\User;
use App\Support\CurrentHousehold;
use App\Support\HouseholdPermissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class HouseholdPeopleController extends Controller
{
    private function owner(Request $request, Household $household): void
    {
        abort_unless($household->users()->whereKey($request->user()->id)->wherePivot('role', 'owner')->exists(), 403);
    }

    public function index(Request $request): Response
    {
        $household = CurrentHousehold::get($request);
        abort_unless($household !== null, 403);
        $this->owner($request, $household);

        return Inertia::render('People', [
            'household' => $household,
            'members' => $household->users()->orderBy('name')->get(['users.id', 'users.name', 'users.email']),
            'roles' => HouseholdRole::where('household_id', $household->id)->orderBy('name')->get(),
            'items' => ExpenseItem::where('household_id', $household->id)->orderBy('name')->get(['id', 'name']),
            'invitations' => HouseholdInvitation::where('household_id', $household->id)->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('id')->get(['id', 'expires_at']),
            'invitationLink' => $request->session()->get('invitation_link'),
            'moduleOptions' => HouseholdPermissions::MODULES,
            'permissionOptions' => HouseholdPermissions::LABELS,
        ]);
    }

    public function saveRole(Request $request, Household $household, ?HouseholdRole $role = null): RedirectResponse
    {
        $this->owner($request, $household);
        if ($role) {
            abort_unless($role->household_id === $household->id, 404);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('household_roles', 'name')->where('household_id', $household->id)->ignore($role?->id)],
            'modules' => ['present', 'array'], 'modules.*' => ['required', 'string', 'distinct', Rule::in(array_keys(HouseholdPermissions::MODULES))],
            'permissions' => ['present', 'array'], 'permissions.*' => ['required', 'string', 'distinct', Rule::in(HouseholdPermissions::defaults())],
        ]);
        DB::transaction(function () use ($request, $household, $role, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->owner($request, $household);
            if ($role) {
                $role->update($data);
            } else {
                HouseholdRole::create([...$data, 'household_id' => $household->id]);
            }
        });

        return to_route('people.index');
    }

    public function updateMember(Request $request, Household $household, User $member): RedirectResponse
    {
        $this->owner($request, $household);
        $data = $request->validate([
            'household_role_id' => ['required', 'integer', Rule::exists('household_roles', 'id')->where('household_id', $household->id)],
            'allowed_item_ids' => ['present', 'nullable', 'array'],
            'allowed_item_ids.*' => ['integer', 'distinct', Rule::exists('expense_items', 'id')->where('household_id', $household->id)],
        ]);
        DB::transaction(function () use ($request, $household, $member, $data) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->owner($request, $household);
            abort_unless($household->users()->whereKey($member->id)->wherePivot('role', 'member')->exists(), 404);
            $household->users()->updateExistingPivot($member->id, ['household_role_id' => $data['household_role_id'] ?? null, 'allowed_item_ids' => $data['allowed_item_ids'] === null ? null : json_encode(array_map('intval', $data['allowed_item_ids']))]);
        });

        return to_route('people.index');
    }

    public function removeMember(Request $request, Household $household, User $member): RedirectResponse
    {
        DB::transaction(function () use ($request, $household, $member) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->owner($request, $household);
            abort_unless($household->users()->whereKey($member->id)->wherePivot('role', 'member')->exists(), 404);
            $household->users()->detach($member->id);
        });

        return to_route('people.index');
    }

    public function deleteRole(Request $request, Household $household, HouseholdRole $role): RedirectResponse
    {
        DB::transaction(function () use ($request, $household, $role) {
            $household = Household::whereKey($household->id)->lockForUpdate()->firstOrFail();
            $this->owner($request, $household);
            abort_unless($role->household_id === $household->id, 404);
            if (DB::table('household_user')->where('household_role_id', $role->id)->exists() || DB::table('household_invitations')->where('household_role_id', $role->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'This role is assigned to a member or invitation and cannot be deleted.']);
            }
            $role->delete();
        });

        return to_route('people.index');
    }
}
