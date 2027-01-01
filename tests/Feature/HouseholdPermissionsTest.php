<?php

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use App\Support\HouseholdPermissions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function permissionSetup(): array
{
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $home->users()->attach($member, ['role' => 'member', 'permissions' => json_encode(HouseholdPermissions::defaults())]);

    return [$home, $owner, $member, $outsider];
}

test('new invitation members receive the known default permissions', function () {
    [$home, $owner, $member, $newMember] = permissionSetup();
    HouseholdInvitation::create(['household_id' => $home->id, 'created_by' => $owner->id, 'token_hash' => hash('sha256', 'token'), 'expires_at' => now()->addDays(7)]);
    $this->actingAs($newMember)->post(route('invitations.accept', 'token'))->assertRedirect(route('dashboard'));
    $pivot = DB::table('household_user')->where('household_id', $home->id)->where('user_id', $newMember->id)->first();
    expect($pivot->role)->toBe('member')->and(json_decode($pivot->permissions, true))->toBe(HouseholdPermissions::defaults());
    expect(json_decode($pivot->modules, true))->toBe(['dashboard', 'expenses', 'items']);
    $this->get(route('trash.index'))->assertForbidden();
    $this->get(route('household.settings'))->assertForbidden();
    $this->get(route('currency.edit'))->assertForbidden();
});

test('owners control modules and hidden modules deny direct reads, actions and offline sync', function () {
    [$home, $owner, $member] = permissionSetup();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $this->actingAs($owner)->put(route('households.members.permissions', [$home, $member]), ['permissions' => HouseholdPermissions::defaults(), 'modules' => ['dashboard']])->assertRedirect();
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('expenses.index'))->assertForbidden();
    $this->get(route('items.index'))->assertForbidden();
    $this->get(route('trash.index'))->assertForbidden();
    $this->get(route('household.settings'))->assertForbidden();
    $this->post(route('expenses.store'), ['expense_item_id' => $item->id])->assertForbidden();
    $this->getJson('/offline-expenses/context')->assertOk()->assertJsonCount(0, 'households');
    $this->postJson('/offline-expenses', ['id' => 'a2e49d85-09e4-4e22-8e4f-c3ec78e17900', 'user_id' => $member->id, 'household_id' => $home->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '2000', 'expense_date' => '2026-12-30'])->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('householdModules', ['dashboard'])->where('householdPermissions', []));
});

test('legacy members keep all modules and cannot grant modules to themselves', function () {
    [$home, $owner, $member] = permissionSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->get(route('household.settings'))->assertOk();
    $this->get(route('trash.index'))->assertOk();
    $this->put(route('households.members.permissions', [$home, $member]), ['permissions' => [], 'modules' => ['dashboard']])->assertForbidden();
});

test('switching households opens a module the member is allowed to see', function () {
    [$home, $owner, $member] = permissionSetup();
    $other = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $other->users()->attach($member, ['role' => 'member', 'permissions' => json_encode([]), 'modules' => json_encode(['items'])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('households.select', $other))->assertRedirect(route('items.index'));
    $this->get(route('items.index'))->assertOk();
    $this->get(route('dashboard'))->assertForbidden();
});

test('login opens an allowed module when dashboard is hidden', function () {
    [$home, $owner, $member] = permissionSetup();
    $home->users()->updateExistingPivot($member->id, ['modules' => json_encode(['items'])]);
    $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])->assertRedirect(route('items.index', absolute: false));
});

test('inline item creation respects item module access while existing items remain usable', function () {
    [$home, $owner, $member] = permissionSetup();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $home->users()->updateExistingPivot($member->id, ['modules' => json_encode(['expenses'])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $expense = ['amount' => '1000', 'expense_date' => '2026-12-30'];
    $this->post(route('expenses.store'), [...$expense, 'expense_item_name' => 'Electricity'])->assertForbidden();
    $this->post(route('expenses.store'), [...$expense, 'expense_item_id' => $item->id])->assertRedirect();
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('householdModules', ['expenses'])->where('householdPermissions', ['expense_create', 'expense_edit', 'expense_trash']));
});

test('only an owner can change permissions for a member of the same household', function () {
    [$home, $owner, $member, $outsider] = permissionSetup();
    $url = route('households.members.permissions', [$home, $member]);
    $this->actingAs($member)->put($url, ['permissions' => []])->assertForbidden();
    $this->actingAs($outsider)->put($url, ['permissions' => []])->assertForbidden();
    $this->actingAs($owner)->put(route('households.members.permissions', [$home, $outsider]), ['permissions' => []])->assertNotFound();
    $this->put(route('households.members.permissions', [$home, $owner]), ['permissions' => []])->assertNotFound();
    $this->put($url, ['permissions' => ['make_owner']])->assertSessionHasErrors('permissions.0');
    $this->put($url, ['permissions' => ['expense_create']])->assertRedirect(route('household.settings'));
    $stored = DB::table('household_user')->where('household_id', $home->id)->where('user_id', $member->id)->value('permissions');
    expect(json_decode($stored, true))->toBe(['expense_create']);
    $this->get(route('household.settings'))->assertInertia(fn (Assert $page) => $page->has('members', 2)->where("memberPermissions.{$member->id}", ['expense_create']));
});

test('server enforces each member permission while still allowing household viewing', function () {
    [$home, $owner, $member] = permissionSetup();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $expense = Expense::create(['household_id' => $home->id, 'created_by' => $owner->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '1000', 'expense_date' => '2026-12-30', 'description' => 'Water']);
    $trashed = Expense::create(['household_id' => $home->id, 'created_by' => $owner->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '1000', 'expense_date' => '2026-12-30', 'description' => 'Water']);
    $trashed->delete();
    $home->users()->updateExistingPivot($member->id, ['permissions' => json_encode([])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('household.settings'))->assertOk();
    $this->get(route('expenses.index'))->assertOk();
    $this->post(route('expenses.store'), [])->assertForbidden();
    $this->put(route('expenses.update', $expense), [])->assertForbidden();
    $this->delete(route('expenses.destroy', $expense))->assertForbidden();
    $this->post(route('expenses.restore', $trashed->id))->assertForbidden();
    $this->post(route('items.store'), [])->assertForbidden();
    $this->put(route('items.update', $item), [])->assertForbidden();
    $this->delete(route('items.destroy', $item))->assertForbidden();
    $this->delete(route('expenses.force-delete', $trashed->id), ['confirmation' => true])->assertForbidden();
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('householdPermissions', []));
});

test('permissions are scoped to each household and owners retain all actions', function () {
    [$home, $owner, $member] = permissionSetup();
    $second = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $second->users()->attach($member, ['role' => 'member', 'permissions' => json_encode(['item_create'])]);
    $home->users()->updateExistingPivot($member->id, ['permissions' => json_encode([])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('items.store'), ['name' => 'Water'])->assertForbidden();
    $this->withSession(['household_id' => $second->id])->post(route('items.store'), ['name' => 'Water'])->assertRedirect();
    $this->actingAs($owner)->withSession(['household_id' => $home->id])->post(route('items.store'), ['name' => 'Water'])->assertRedirect();
});

test('creating a new item while adding an expense requires item creation permission', function () {
    [$home, $owner, $member] = permissionSetup();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $home->users()->updateExistingPivot($member->id, ['permissions' => json_encode(['expense_create'])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $input = ['amount' => '1000', 'expense_date' => '2026-12-30'];

    $this->post(route('expenses.store'), [...$input, 'expense_item_name' => 'Electricity'])->assertForbidden();
    $this->post(route('expenses.store'), [...$input, 'expense_item_id' => $item->id])->assertRedirect();
    $this->assertDatabaseMissing('expense_items', ['household_id' => $home->id, 'name_key' => 'electricity']);
});

test('ownership transfer gives the former owner default member permissions', function () {
    [$home, $owner, $member] = permissionSetup();
    $home->users()->updateExistingPivot($member->id, ['permissions' => json_encode([])]);
    $this->actingAs($owner)->post(route('households.transfer', $home), ['user_id' => $member->id])->assertRedirect();
    $previous = DB::table('household_user')->where('household_id', $home->id)->where('user_id', $owner->id)->first();
    expect($previous->role)->toBe('member')->and(json_decode($previous->permissions, true))->toBe(HouseholdPermissions::defaults());
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('items.store'), ['name' => 'Water'])->assertRedirect();
});

test('members can see only their selected household data even when other households exist', function () {
    [$home, $owner, $member, $outsider] = permissionSetup();
    $other = Household::create(['name' => 'Private home', 'currency' => 'UGX']);
    $other->users()->attach($outsider, ['role' => 'owner']);
    $item = ExpenseItem::create(['household_id' => $other->id, 'name' => 'Private item', 'name_key' => 'private item']);
    $expense = Expense::create(['household_id' => $other->id, 'created_by' => $outsider->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '9999', 'expense_date' => now()->toDateString(), 'description' => 'Private item']);
    $this->actingAs($member)->withSession(['household_id' => $other->id]);
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('household.id', $home->id)->has('expenses.data', 0)->has('items', 0));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('currentHousehold.id', $home->id)->where('total', '0'));
    $this->put(route('expenses.update', $expense), [])->assertNotFound();
    $this->post(route('households.select', $other))->assertForbidden();
});
