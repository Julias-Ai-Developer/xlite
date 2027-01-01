<?php

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\HouseholdRole;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function restrictedFixture(): array
{
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $rent = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent']);
    $food = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Food', 'name_key' => 'food']);
    $role = HouseholdRole::create(['household_id' => $home->id, 'name' => 'Viewer', 'modules' => ['dashboard', 'expenses', 'items', 'trash'], 'permissions' => ['expense_create', 'expense_edit', 'expense_trash', 'expense_restore']]);
    $home->users()->attach($member, ['role' => 'member', 'household_role_id' => $role->id, 'allowed_item_ids' => json_encode([$rent->id])]);
    $base = ['household_id' => $home->id, 'created_by' => $owner->id, 'payer_id' => $owner->id, 'currency' => 'UGX', 'expense_date' => now()->toDateString()];
    $rentExpense = Expense::create([...$base, 'expense_item_id' => $rent->id, 'description' => 'Rent', 'amount' => '1000']);
    $foodExpense = Expense::create([...$base, 'expense_item_id' => $food->id, 'description' => 'Food', 'amount' => '9000']);

    return [$owner, $member, $home, $rent, $food, $role, $rentExpense, $foodExpense];
}

test('item access filters dashboard, history, items, trash and offline context', function () {
    [$owner, $member, $home, $rent, $food, $role, $rentExpense, $foodExpense] = restrictedFixture();
    $trashed = Expense::create(['household_id' => $home->id, 'created_by' => $owner->id, 'expense_item_id' => $food->id, 'description' => 'Food', 'amount' => '2000', 'currency' => 'UGX', 'expense_date' => now()->toDateString()]);
    $trashed->delete();
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('total', '1000')->where('expenseCount', 1)->has('breakdown', 1)->where('breakdown.0.name', 'Rent'));
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('total', '1000')->has('items', 1)->where('items.0.name', 'Rent')->has('expenses.data', 1));
    $this->get(route('items.index'))->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.name', 'Rent'));
    $this->get(route('trash.index'))->assertInertia(fn (Assert $page) => $page->where('trashed.total', 0));
    $this->getJson('/offline-expenses/context')->assertOk()->assertJsonCount(1, 'households.0.items')->assertJsonPath('households.0.items.0.id', $rent->id);
    $this->get(route('people.index'))->assertForbidden();
    $this->delete(route('expenses.destroy', $foodExpense))->assertNotFound();
    $this->post(route('expenses.restore', $trashed->id))->assertNotFound();
    $payload = ['amount' => '100', 'expense_date' => now()->toDateString(), 'expense_item_id' => $food->id];
    $this->post(route('expenses.store'), $payload)->assertSessionHasErrors('expense_item_id');
    $this->put(route('expenses.update', $rentExpense), $payload)->assertSessionHasErrors('expense_item_id');
    $this->post(route('expenses.store'), ['amount' => '100', 'expense_date' => now()->toDateString(), 'expense_item_name' => 'Food'])->assertNotFound();
    $this->post(route('expenses.store'), ['amount' => '100', 'expense_date' => now()->toDateString(), 'expense_item_name' => 'Unknown'])->assertNotFound();
    $this->postJson('/offline-expenses', [...$payload, 'id' => 'a2e49d85-09e4-4e22-8e4f-c3ec78e17900', 'user_id' => $member->id, 'household_id' => $home->id, 'currency' => 'UGX'])->assertForbidden();
});

test('roles are household scoped, reusable and only the owner may manage them', function () {
    [$owner, $member, $home, $rent, $food, $role] = restrictedFixture();
    $other = User::factory()->create();
    $otherHome = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $otherHome->users()->attach($other, ['role' => 'owner']);
    $foreign = HouseholdRole::create(['household_id' => $otherHome->id, 'name' => 'Other', 'modules' => [], 'permissions' => []]);
    $url = route('households.people.update', [$home, $member]);
    $this->actingAs($member)->put($url, ['household_role_id' => $role->id, 'allowed_item_ids' => null])->assertForbidden();
    $this->actingAs($owner)->put($url, ['allowed_item_ids' => [$rent->id]])->assertSessionHasErrors('household_role_id');
    $this->actingAs($owner)->put($url, ['household_role_id' => $foreign->id, 'allowed_item_ids' => null])->assertSessionHasErrors('household_role_id');
    $this->put($url, ['household_role_id' => $role->id, 'allowed_item_ids' => [$food->id]])->assertRedirect(route('people.index'));
    $this->put(route('households.roles.update', [$home, $role]), ['name' => 'Viewer', 'modules' => ['expenses'], 'permissions' => []])->assertRedirect();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->get(route('dashboard'))->assertForbidden();
    $this->post(route('expenses.store'), [])->assertForbidden();
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.name', 'Food'));
    $this->getJson('/offline-expenses/context')->assertOk()->assertJsonCount(0, 'households');
});

test('invitation binds selected role and item access before acceptance', function () {
    [$owner, $member, $home, $rent, $food, $role] = restrictedFixture();
    $newMember = User::factory()->create();
    $role->update(['modules' => ['expenses']]);
    $this->actingAs($owner)->withSession(['household_id' => $home->id])->post(route('invitations.store', $home), ['household_role_id' => $role->id, 'allowed_item_ids' => [$rent->id], 'return_to' => 'people'])->assertRedirect(route('people.index'));
    $url = session('invitation_link');
    $token = basename(parse_url($url, PHP_URL_PATH));
    $this->actingAs($newMember)->post(route('invitations.accept', $token))->assertRedirect(route('expenses.index'));
    $membership = $home->users()->whereKey($newMember->id)->firstOrFail()->pivot;
    expect((int) $membership->household_role_id)->toBe($role->id)->and(json_decode($membership->allowed_item_ids, true))->toBe([$rent->id]);
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('total', '1000')->has('items', 1));
});

test('empty item access denies every item and foreign items cannot be granted', function () {
    [$owner, $member, $home, $rent, $food, $role] = restrictedFixture();
    $otherHome = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $foreignItem = ExpenseItem::create(['household_id' => $otherHome->id, 'name' => 'Foreign', 'name_key' => 'foreign']);
    $url = route('households.people.update', [$home, $member]);
    $this->actingAs($owner)->put($url, ['household_role_id' => $role->id, 'allowed_item_ids' => [$foreignItem->id]])->assertSessionHasErrors('allowed_item_ids.0');
    $this->put($url, ['household_role_id' => $role->id, 'allowed_item_ids' => []])->assertRedirect();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->has('items', 0)->has('expenses.data', 0)->where('total', '0'));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('total', '0')->where('expenseCount', 0));
});

test('roles cannot be created or assigned by a member, and assigned roles cannot be deleted', function () {
    [$owner, $member, $home, $rent, $food, $role] = restrictedFixture();
    $input = ['name' => 'Observer', 'modules' => ['expenses'], 'permissions' => []];
    $this->actingAs($member)->post(route('households.roles.store', $home), $input)->assertForbidden();
    $this->actingAs($owner)->post(route('households.roles.store', $home), $input)->assertRedirect(route('people.index'));
    $this->assertDatabaseHas('household_roles', ['household_id' => $home->id, 'name' => 'Observer']);
    $this->delete(route('households.roles.destroy', [$home, $role]))->assertSessionHasErrors('role');
    $this->assertDatabaseHas('household_roles', ['id' => $role->id]);
    $this->get(route('people.index'))->assertInertia(fn (Assert $page) => $page->component('People')->has('members', 2)->has('roles', 2));
});
