<?php

use App\Models\BillPaymentAllocation;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\MonthlyBill;
use App\Models\ShoppingListItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 1, 2));
});

function auditHome(): array
{
    $owner = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);

    return [$owner, $home];
}

test('forms cannot save into a household switched in another tab', function () {
    [$owner, $home] = auditHome();
    $other = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $other->users()->attach($owner, ['role' => 'owner']);
    $this->actingAs($owner)->withSession(['household_id' => $other->id]);
    foreach ([
        ['/expenses', ['expense_item_name' => 'Milk', 'amount' => '100', 'expense_date' => '2027-01-02']],
        ['/items', ['name' => 'Milk', 'default_type' => 'occasional']],
        ['/shopping', ['expense_item_name' => 'Milk', 'expected_amount' => '100']],
        ['/bills', ['expense_item_name' => 'Rent', 'expected_amount' => '100', 'start_month' => '2027-01']],
    ] as [$path, $data]) {
        $this->post($path, [...$data, 'household_id' => $home->id])->assertSessionHasErrors('household_id');
        $this->post($path, $data)->assertSessionHasErrors('household_id');
    }
    expect(Expense::count())->toBe(0)->and(ExpenseItem::count())->toBe(0)->and(MonthlyBill::count())->toBe(0);
    $this->post('/items', ['household_id' => $other->id, 'name' => 'Milk', 'default_type' => 'occasional'])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('expense_items', ['household_id' => $other->id, 'name' => 'Milk']);
});

test('monthly items cannot silently become occasional expenses online or offline', function () {
    [$owner, $home] = auditHome();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent', 'default_type' => 'monthly']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->get('/expenses')->assertInertia(fn (Assert $page) => $page->has('items', 0));
    $this->post('/expenses', ['household_id' => $home->id, 'expense_item_id' => $item->id, 'amount' => '100', 'expense_date' => '2027-01-02'])->assertSessionHasErrors('expense_item_id');
    $this->postJson('/offline-expenses', ['id' => 'a2e49d85-09e4-4e22-8e4f-c3ec78e17900', 'user_id' => $owner->id, 'household_id' => $home->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '100', 'expense_date' => '2027-01-02'])->assertStatus(422);
    expect(Expense::count())->toBe(0);
});

test('rounding that changes bill payment status aborts the entire currency conversion', function () {
    [$owner, $home] = auditHome();
    $home->update(['currency' => 'USD']);
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent', 'default_type' => 'monthly']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/bills', ['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '0.02', 'start_month' => '2027-01'])->assertSessionHasNoErrors();
    $bill = MonthlyBill::firstOrFail();
    foreach ([1, 2] as $i) {
        $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '0.01']]])->assertSessionHasNoErrors();
    }
    $this->patch('/settings/currency', ['household_id' => $home->id, 'source_currency' => 'USD', 'currency' => 'UGX', 'expense_count' => 2, 'rate' => '50', 'confirmation' => true])->assertSessionHasErrors('rate');
    expect($home->fresh()->currency)->toBe('USD')->and($bill->fresh()->expected_amount)->toBe('2')->and(Expense::sum('amount'))->toEqual(2)->and(BillPaymentAllocation::sum('amount'))->toEqual(2);
    $this->assertDatabaseCount('currency_conversions', 0);
});

test('only the owner can remove a member and owners must transfer before leaving', function () {
    [$owner, $home] = auditHome();
    $member = User::factory()->create();
    $home->users()->attach($member, ['role' => 'member']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->delete("/households/{$home->id}/people/{$owner->id}")->assertForbidden();
    $this->actingAs($owner)->delete("/households/{$home->id}/membership")->assertSessionHasErrors('household');
    $this->delete("/households/{$home->id}/people/{$member->id}")->assertRedirect();
    $this->assertDatabaseMissing('household_user', ['household_id' => $home->id, 'user_id' => $member->id]);
    $this->assertDatabaseHas('household_user', ['household_id' => $home->id, 'user_id' => $owner->id]);
});

test('members can leave while their historical expenses remain', function () {
    [$owner, $home] = auditHome();
    $member = User::factory()->create();
    $home->users()->attach($member, ['role' => 'member']);
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Milk', 'name_key' => 'milk']);
    $expense = Expense::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'payer_id' => $member->id, 'created_by' => $member->id, 'amount' => '100', 'currency' => 'UGX', 'expense_date' => '2027-01-02', 'description' => 'Milk', 'expense_type' => 'occasional']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->delete("/households/{$home->id}/membership")->assertRedirect();
    $this->assertDatabaseMissing('household_user', ['household_id' => $home->id, 'user_id' => $member->id]);
    $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'payer_id' => $member->id]);
});

test('ended bills preserve outstanding balances and cannot allocate past the end', function () {
    [$owner, $home] = auditHome();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent', 'default_type' => 'monthly']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/bills', ['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01'])->assertSessionHasNoErrors();
    $bill = MonthlyBill::firstOrFail();
    $this->patch("/bills/{$bill->id}/end", ['end_month' => '2027-01'])->assertSessionHasNoErrors();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $page) => $page->where('bills.0.status', 'Ended')->where('bills.0.next_unpaid_month', '2027-01'));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '100'], ['month' => '2027-02', 'amount' => '1']]])->assertSessionHasErrors('amount');
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '100']]])->assertSessionHasNoErrors();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $page) => $page->where('bills.0.next_unpaid_month', null));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-02', 'amount' => '100']]])->assertSessionHasErrors('amount');
    $this->patch("/bills/{$bill->id}/end", ['end_month' => null])->assertSessionHasNoErrors();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $page) => $page->where('bills.0.next_unpaid_month', '2027-02'));
});

test('expense group pagination preserves totals, filters and later pages', function () {
    [$owner, $home] = auditHome();
    for ($i = 1; $i <= 25; $i++) {
        $item = ExpenseItem::create(['household_id' => $home->id, 'name' => "Item $i", 'name_key' => "item $i"]);
        Expense::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'created_by' => $owner->id, 'payer_id' => $owner->id, 'amount' => '100', 'currency' => 'UGX', 'expense_date' => '2027-01-02', 'description' => $item->name]);
    }
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->get('/expenses?period=all')->assertInertia(fn (Assert $page) => $page->where('total', '2500')->where('expenses.total', 25)->has('expenses.data', 20));
    $this->get('/expenses?period=all&page=2')->assertInertia(fn (Assert $page) => $page->where('total', '2500')->has('expenses.data', 5)->where('expenses.current_page', 2));
    $this->get('/expenses?period=all&search=Item%201')->assertInertia(fn (Assert $page) => $page->where('total', '1100')->where('expenses.total', 11));
});

test('shopping pagination groups items before loading their entries', function () {
    [$owner, $home] = auditHome();
    for ($i = 1; $i <= 25; $i++) {
        $item = ExpenseItem::create(['household_id' => $home->id, 'name' => "Item $i", 'name_key' => "item $i"]);
        ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100']);
    }
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->get('/shopping')->assertInertia(fn (Assert $page) => $page->has('shopping', 20)->where('shoppingPages.last_page', 2));
    $this->get('/shopping?page=2')->assertInertia(fn (Assert $page) => $page->has('shopping', 5)->where('shoppingPages.current_page', 2));
});

test('item histories are bounded and paginate expenses and shopping without crossing household access', function () {
    [$owner, $home] = auditHome();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Milk', 'name_key' => 'milk']);
    for ($i = 0; $i < 45; $i++) {
        Expense::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'created_by' => $owner->id, 'payer_id' => $owner->id, 'amount' => '100', 'currency' => 'UGX', 'expense_date' => '2027-01-02', 'description' => 'Milk']);
        ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100', 'bought_at' => now()]);
    }
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->get('/expenses?period=all')->assertInertia(fn (Assert $page) => $page->where('expenses.data.0.payment_count', 45)->where('expenses.data.0.amount', '4500')->has('expenses.data.0.entries', 20));
    $this->getJson("/expenses/history?household_id={$home->id}&period=all&key=item:{$item->id}&page=3")->assertOk()->assertJsonCount(5, 'entries')->assertJsonPath('total', 45);
    $this->get('/shopping')->assertInertia(fn (Assert $page) => $page->has('shopping', 20)->where('shoppingSummaries.0.bought_count', 45));
    $this->getJson("/shopping/items/{$item->id}/history?household_id={$home->id}&page=3")->assertOk()->assertJsonCount(5, 'entries')->assertJsonPath('total', 45);
    $member = User::factory()->create();
    $home->users()->attach($member, ['role' => 'member', 'allowed_item_ids' => '[]']);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->getJson("/expenses/history?household_id={$home->id}&period=all&key=item:{$item->id}")->assertOk()->assertJsonCount(0, 'entries');
    $this->getJson("/shopping/items/{$item->id}/history?household_id={$home->id}")->assertNotFound();
});

test('monthly allocations stay together when payment history is paginated', function () {
    [$owner, $home] = auditHome();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent', 'default_type' => 'monthly']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/bills', ['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01'])->assertSessionHasNoErrors();
    $bill = MonthlyBill::firstOrFail();
    for ($i = 0; $i < 20; $i++) {
        Expense::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'created_by' => $owner->id, 'payer_id' => $owner->id, 'amount' => '1', 'currency' => 'UGX', 'expense_date' => '2027-01-02', 'description' => 'Rent', 'expense_type' => 'occasional']);
    }
    $payment = Expense::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'created_by' => $owner->id, 'payer_id' => $owner->id, 'amount' => '200', 'currency' => 'UGX', 'expense_date' => '2026-12-31', 'description' => 'Rent', 'expense_type' => 'monthly']);
    foreach (['2027-01-01', '2027-02-01'] as $month) {
        BillPaymentAllocation::create(['expense_id' => $payment->id, 'monthly_bill_id' => $bill->id, 'month' => $month, 'amount' => '100']);
    }
    $this->getJson("/expenses/history?household_id={$home->id}&period=all&key=item:{$item->id}&page=2")
        ->assertOk()->assertJsonPath('total', 21)->assertJsonCount(2, 'entries')
        ->assertJsonPath('entries.0.id', $payment->id)->assertJsonPath('entries.1.id', $payment->id)
        ->assertJsonPath('entries.0.covered_month_count', 2)->assertJsonPath('entries.1.covered_month_count', 2);
});

test('expense groups combine legacy names and item records correctly with strict-compatible grouping', function () {
    [$owner, $home] = auditHome();
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Milk', 'name_key' => 'milk']);
    $category = Category::create(['household_id' => $home->id, 'name' => 'Legacy food']);
    $base = ['household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX', 'expense_date' => '2027-01-02'];
    Expense::create([...$base, 'expense_item_id' => $item->id, 'description' => 'Milk', 'amount' => '100']);
    Expense::create([...$base, 'expense_item_id' => $item->id, 'description' => 'Old milk name', 'amount' => '200']);
    Expense::create([...$base, 'description' => null, 'category_id' => $category->id, 'amount' => '300']);
    Expense::create([...$base, 'description' => 'Legacy food', 'amount' => '400']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id])->get('/expenses?period=all')
        ->assertInertia(fn (Assert $page) => $page->where('expenses.total', 2)->where('total', '1000')
            ->where('expenses.data.0.payment_count', 2)->where('expenses.data.0.amount', '700')
            ->where('expenses.data.1.payment_count', 2)->where('expenses.data.1.amount', '300'));
});
