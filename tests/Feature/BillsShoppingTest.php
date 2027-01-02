<?php

use App\Models\BillPaymentAllocation;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\HouseholdRole;
use App\Models\MonthlyBill;
use App\Models\ShoppingListItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 1, 2));
});
function planningSetup(): array
{
    $owner = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $item = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Rent', 'name_key' => 'rent']);

    return [$owner, $home, $item];
}
test('monthly payments allocate multiple months and trash and restore change the bill status', function () {
    [$owner,$home,$item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100000', 'due_day' => 1, 'start_month' => '2027-01'])->assertRedirect();
    $bill = MonthlyBill::firstOrFail();
    $this->get('/bills?month=2027-01')->assertInertia(fn (Assert $p) => $p->where('bills.0.status', 'Due'));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '100000'], ['month' => '2027-02', 'amount' => '100000']]])->assertRedirect();
    $expense = Expense::firstOrFail();
    expect($expense->amount)->toBe('200000')->and($expense->expense_type)->toBe('monthly')->and(BillPaymentAllocation::count())->toBe(2);
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $p) => $p->where('bills.0.status', 'Paid'));
    $this->delete("/expenses/{$expense->id}")->assertRedirect();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $p) => $p->where('bills.0.status', 'Upcoming'));
    $this->post("/expenses/{$expense->id}/restore")->assertRedirect();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $p) => $p->where('bills.0.status', 'Paid'));
});
test('shopping purchase creates one occasional expense and cannot be submitted twice', function () {
    [$owner,$home,$item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/shopping', ['expense_item_id' => $item->id, 'expected_amount' => '100'])->assertRedirect();
    $row = ShoppingListItem::firstOrFail();
    $payload = ['amount' => '120', 'expense_date' => '2027-01-02'];
    $this->post("/shopping/{$row->id}/buy", $payload)->assertRedirect();
    expect(Expense::count())->toBe(1)->and(Expense::first()->amount)->toBe('120')->and(Expense::first()->expense_type)->toBe('occasional');
    $this->post("/shopping/{$row->id}/buy", $payload)->assertSessionHasErrors('amount');
    expect(Expense::count())->toBe(1);
});
test('restricted members cannot see or purchase other expense items', function () {
    [$owner,$home,$item] = planningSetup();
    $member = User::factory()->create();
    $role = HouseholdRole::create(['household_id' => $home->id, 'name' => 'Shopper', 'modules' => ['shopping', 'expenses'], 'permissions' => ['shopping_manage', 'shopping_buy', 'expense_create']]);
    $home->users()->attach($member, ['role' => 'member', 'household_role_id' => $role->id, 'allowed_item_ids' => json_encode([])]);
    $row = ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->get('/shopping')->assertInertia(fn (Assert $p) => $p->has('shopping', 0));
    $this->post("/shopping/{$row->id}/buy", ['amount' => '100', 'expense_date' => '2027-01-02'])->assertNotFound();
    expect(Expense::count())->toBe(0);
});

test('previous unpaid months are surfaced and partial payments remain due', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'due_day' => 31, 'start_month' => '2026-12'])->assertRedirect();
    $bill = MonthlyBill::firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2026-12', 'amount' => '40']]])->assertRedirect();
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $p) => $p->where('bills.0.due_date', '2027-02-28')->where('overdue.0.remaining', '60'));
    $this->get('/bills?month=2026-12')->assertInertia(fn (Assert $p) => $p->where('bills.0.status', 'Partly paid'));
});

test('currency conversion includes bill and shopping planned amounts and payment allocations', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'due_day' => 1, 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '100'], ['month' => '2027-02', 'amount' => '100']]]);
    $shoppingItem = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Food', 'name_key' => 'food']);
    $this->post('/shopping', ['expense_item_id' => $shoppingItem->id, 'expected_amount' => '50']);
    $this->patch('/settings/currency', ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'USD', 'expense_count' => 1, 'rate' => '0.01', 'confirmation' => true])->assertRedirect()->assertSessionHasNoErrors();
    expect($bill->fresh()->expected_amount)->toBe('100')->and(ShoppingListItem::first()->expected_amount)->toBe('50')->and(Expense::first()->amount)->toBe('200')->and(BillPaymentAllocation::first()->amount)->toBe('100');
});

test('owners can update a bill and the due day defaults to the first', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01'])->assertRedirect()->assertSessionHasNoErrors();
    $bill = MonthlyBill::firstOrFail();
    expect($bill->due_day)->toBe(1);
    $this->put("/bills/{$bill->id}", ['expense_item_id' => $item->id, 'expected_amount' => '150', 'due_day' => 15, 'start_month' => '2027-01'])->assertRedirect()->assertSessionHasNoErrors();
    expect($bill->fresh()->expected_amount)->toBe('150')->and($bill->fresh()->due_day)->toBe(15);
});

test('monthly item amount history and automatic payment allocations respect partial payments and rate changes', function () {
    [$owner, $home] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/items', ['name' => 'Electricity', 'default_type' => 'monthly'])->assertRedirect()->assertSessionHasNoErrors();
    $item = ExpenseItem::where('name', 'Electricity')->firstOrFail();
    expect(MonthlyBill::where('expense_item_id', $item->id)->exists())->toBeFalse();
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '15000', 'due_day' => 1, 'start_month' => '2027-01'])->assertRedirect()->assertSessionHasNoErrors();
    $bill = MonthlyBill::where('expense_item_id', $item->id)->firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '50000', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '15000'], ['month' => '2027-02', 'amount' => '15000'], ['month' => '2027-03', 'amount' => '15000'], ['month' => '2027-04', 'amount' => '5000']]])->assertRedirect()->assertSessionHasNoErrors();
    expect(Expense::first()->amount)->toBe('50000')->and(BillPaymentAllocation::count())->toBe(4);
    $this->put("/bills/{$bill->id}", ['expense_item_id' => $item->id, 'expected_amount' => '20000', 'due_day' => 1, 'start_month' => '2027-01', 'effective_month' => '2027-04'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get('/bills?month=2027-03')->assertInertia(fn (Assert $p) => $p->where('bills.0.expected_amount', '15000')->where('bills.0.status', 'Paid'));
    $this->get('/bills?month=2027-04')->assertInertia(fn (Assert $p) => $p->where('bills.0.expected_amount', '20000')->where('bills.0.status', 'Partly paid'));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '25000', 'start_month' => '2027-04', 'allocations' => [['month' => '2027-04', 'amount' => '15000'], ['month' => '2027-05', 'amount' => '10000']]])->assertRedirect()->assertSessionHasNoErrors();
    expect(Expense::count())->toBe(2);
});

test('stale allocation preview is rejected and no payment is recorded', function () {
    [$owner,$home,$item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '15000', 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '50000', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '50000']]])->assertSessionHasErrors('amount');
    expect(Expense::count())->toBe(0);
});

test('new searchable items are created atomically for bills and shopping', function () {
    [$owner,$home] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/shopping', ['expense_item_name' => 'Milk', 'expected_amount' => '3000'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ExpenseItem::where('name', 'Milk')->exists())->toBeTrue();
    $this->post('/bills', ['expense_item_name' => 'Water', 'expected_amount' => '15000', 'start_month' => '2027-01'])->assertRedirect()->assertSessionHasNoErrors();
    expect(ExpenseItem::where('name', 'Water')->first()->default_type)->toBe('monthly');
    $this->post('/shopping', ['expense_item_name' => 'Never Saved', 'expected_amount' => 'bad'])->assertSessionHasErrors('expected_amount');
    expect(ExpenseItem::where('name', 'Never Saved')->exists())->toBeFalse();
});

test('restricted members cannot create items from shopping or see restricted items by name', function () {
    [$owner,$home,$item] = planningSetup();
    $member = User::factory()->create();
    $role = HouseholdRole::create(['household_id' => $home->id, 'name' => 'Shopper', 'modules' => ['shopping', 'items'], 'permissions' => ['shopping_manage', 'item_create']]);
    $home->users()->attach($member, ['role' => 'member', 'household_role_id' => $role->id, 'allowed_item_ids' => json_encode([])]);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post('/shopping', ['expense_item_name' => 'New thing', 'expected_amount' => '100'])->assertForbidden();
    $this->post('/shopping', ['expense_item_name' => 'Rent', 'expected_amount' => '100'])->assertNotFound();
    expect(ExpenseItem::where('name', 'New thing')->exists())->toBeFalse()->and(ShoppingListItem::count())->toBe(0);
});

test('currency conversion converts every historical monthly amount', function () {
    [$owner,$home,$item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $this->put("/bills/{$bill->id}", ['expense_item_id' => $item->id, 'expected_amount' => '200', 'start_month' => '2027-01', 'effective_month' => '2027-03']);
    $this->patch('/settings/currency', ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'USD', 'expense_count' => 0, 'rate' => '0.02', 'confirmation' => true])->assertSessionHasNoErrors();
    expect($bill->fresh()->periods->pluck('amount')->all())->toBe(['200', '400']);
    $this->get('/bills?month=2027-02')->assertInertia(fn (Assert $p) => $p->where('bills.0.expected_amount', '200'));
});

test('expense details split monthly payments by covered month without adding a history filter', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '15000', 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '15000'], ['month' => '2027-02', 'amount' => '15000'], ['month' => '2027-03', 'amount' => '5000']]]);
    $expense = Expense::firstOrFail();
    $this->get('/expenses?period=all')->assertInertia(fn (Assert $p) => $p
        ->where('total', '35000')->where('expenses.data.0.payment_count', 1)->has('expenses.data.0.entries', 3)
        ->where('expenses.data.0.entries.0.id', $expense->id)->where('expenses.data.0.entries.0.covered_month', '2027-01-01')
        ->where('expenses.data.0.entries.1.id', $expense->id)->where('expenses.data.0.entries.1.covered_month', '2027-02-01')
        ->where('expenses.data.0.entries.2.amount', '5000')->where('expenses.data.0.entries.2.payment_amount', '35000')
        ->where('expenses.data.0.entries.2.covered_month_count', 3));
    $this->get('/expenses?period=all&covered_month=2027-02')->assertInertia(fn (Assert $p) => $p->where('total', '35000')->has('expenses.data.0.entries', 3)->missing('filters.covered_month'));
    $this->delete("/expenses/{$expense->id}")->assertRedirect();
    $this->get('/expenses?period=all')->assertInertia(fn (Assert $p) => $p->where('total', '0')->has('expenses.data', 0));
    $this->post("/expenses/{$expense->id}/restore")->assertRedirect();
    $this->get('/expenses?period=all')->assertInertia(fn (Assert $p) => $p->where('total', '35000'));
});

test('monthly payments start at the next unpaid month and cannot duplicate or skip months', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '40', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '40']]])->assertSessionHasNoErrors();
    $this->get('/bills')->assertInertia(fn (Assert $p) => $p->where('bills.0.next_unpaid_month', '2027-01'));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '60', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '60']]])->assertSessionHasNoErrors();
    $this->get('/bills')->assertInertia(fn (Assert $p) => $p->where('bills.0.next_unpaid_month', '2027-02'));
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '100', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '100']]])->assertSessionHasErrors('start_month');
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'amount' => '100', 'start_month' => '2027-03', 'allocations' => [['month' => '2027-03', 'amount' => '100']]])->assertSessionHasErrors('start_month');
    $this->post("/bills/{$bill->id}/payments", ['expense_date' => '2027-01-02', 'allocations' => [['month' => '2027-01', 'amount' => '100']]])->assertSessionHasErrors('amount');
    expect(Expense::count())->toBe(2);
});

test('trashing a payment reopens its month and conflicting restores are rejected', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $item->update(['default_type' => 'monthly']);
    $this->post('/bills', ['expense_item_id' => $item->id, 'expected_amount' => '100', 'start_month' => '2027-01']);
    $bill = MonthlyBill::firstOrFail();
    $payment = ['expense_date' => '2027-01-02', 'amount' => '100', 'start_month' => '2027-01', 'allocations' => [['month' => '2027-01', 'amount' => '100']]];
    $this->post("/bills/{$bill->id}/payments", $payment)->assertSessionHasNoErrors();
    $original = Expense::firstOrFail();
    $this->delete("/expenses/{$original->id}")->assertRedirect();
    $this->get('/bills')->assertInertia(fn (Assert $p) => $p->where('bills.0.next_unpaid_month', '2027-01'));
    $this->post("/bills/{$bill->id}/payments", $payment)->assertSessionHasNoErrors();
    $this->post("/expenses/{$original->id}/restore")->assertSessionHasErrors('expense');
    expect(Expense::count())->toBe(1)->and($original->fresh()->trashed())->toBeTrue();
});

test('shopping permits one planned entry per item and retains repeat purchase history', function () {
    [$owner,$home,$item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post('/shopping', ['expense_item_id' => $item->id, 'expected_amount' => '100'])->assertSessionHasNoErrors();
    $first = ShoppingListItem::firstOrFail();
    $this->post('/shopping', ['expense_item_name' => 'rent', 'expected_amount' => '200'])->assertSessionHasErrors('expense_item_id');
    expect(ShoppingListItem::count())->toBe(1);
    $this->post("/shopping/{$first->id}/buy", ['expense_date' => '2027-01-02', 'amount' => '120'])->assertSessionHasNoErrors();
    $this->post('/shopping', ['expense_item_id' => $item->id, 'expected_amount' => '200'])->assertSessionHasNoErrors();
    $this->get('/shopping')->assertInertia(fn (Assert $p) => $p->has('shopping', 2)->where('shopping.1.expense.amount', '120')->where('shopping.1.expense.expense_date', '2027-01-02'));
    expect(ShoppingListItem::whereNull('bought_at')->count())->toBe(1)->and(ShoppingListItem::whereNotNull('bought_at')->count())->toBe(1);
});

test('older duplicate shopping entries remain editable and cannot create new duplicates', function () {
    [$owner, $home, $item] = planningSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $first = ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '100']);
    ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $item->id, 'expected_amount' => '200']);
    $this->put("/shopping/{$first->id}", ['expense_item_id' => $item->id, 'expected_amount' => '150'])->assertSessionHasNoErrors();
    $this->post('/shopping', ['expense_item_id' => $item->id, 'expected_amount' => '300'])->assertSessionHasErrors('expense_item_id');
    expect($first->fresh()->expected_amount)->toBe('150')->and(ShoppingListItem::count())->toBe(2);
});

test('shopping and monthly bills show only eligible item types and preserve older records', function () {
    [$owner, $home, $occasional] = planningSetup();
    $monthly = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Power', 'name_key' => 'power', 'default_type' => 'monthly']);
    $unspecified = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Other', 'name_key' => 'other', 'default_type' => 'unspecified']);
    $legacy = ShoppingListItem::create(['household_id' => $home->id, 'expense_item_id' => $monthly->id, 'expected_amount' => '100']);
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->get('/shopping')->assertInertia(fn (Assert $p) => $p->has('items', 2)->where('items.0.name', 'Other')->where('items.1.name', 'Rent')->has('shopping', 0));
    $this->get('/bills')->assertInertia(fn (Assert $p) => $p->has('items', 1)->where('items.0.name', 'Power'));
    $this->post('/shopping', ['expense_item_id' => $monthly->id, 'expected_amount' => '100'])->assertSessionHasErrors('expense_item_id');
    $this->post('/shopping', ['expense_item_name' => 'power', 'expected_amount' => '100'])->assertSessionHasErrors('expense_item_id');
    $this->post("/shopping/{$legacy->id}/buy", ['amount' => '100', 'expense_date' => '2027-01-02'])->assertSessionHasErrors('amount');
    $this->post('/bills', ['expense_item_id' => $occasional->id, 'expected_amount' => '100', 'start_month' => '2027-01'])->assertSessionHasErrors('expense_item_id');
    $this->post('/bills', ['expense_item_name' => 'rent', 'expected_amount' => '100', 'start_month' => '2027-01'])->assertSessionHasErrors('expense_item_id');
    $this->post('/bills', ['expense_item_id' => $unspecified->id, 'expected_amount' => '100', 'start_month' => '2027-01'])->assertSessionHasErrors('expense_item_id');
    expect(ShoppingListItem::find($legacy->id))->not->toBeNull()->and(Expense::count())->toBe(0);
    $this->post('/shopping', ['expense_item_id' => $occasional->id, 'expected_amount' => '100'])->assertSessionHasNoErrors();
    $this->put("/items/{$occasional->id}", ['name' => 'Rent', 'default_type' => 'monthly'])->assertSessionHasErrors('default_type');
    expect($occasional->fresh()->default_type)->toBe('occasional');
});
