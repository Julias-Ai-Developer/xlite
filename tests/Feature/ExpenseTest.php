<?php

use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\User;
use App\Support\MoneyAmount;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 12, 30));
});

test('expense groups and totals respect month, all, quick dates, custom range and search', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $base = [...expenseInput($category, $owner), 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX'];
    Expense::create([...$base, 'amount' => '50000', 'expense_date' => '2026-12-30']);
    Expense::create([...$base, 'amount' => '30000', 'expense_date' => '2026-12-29']);
    Expense::create([...$base, 'amount' => '20000', 'expense_date' => '2026-11-15']);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('total', '80000')->has('expenses.data', 1)->where('expenses.data.0.amount', '80000')->has('expenses.data.0.entries', 2));
    $this->get(route('expenses.index', ['period' => 'all']))->assertInertia(fn (Assert $page) => $page->where('total', '100000')->has('expenses.data.0.entries', 3));
    $this->get(route('expenses.index', ['period' => 'month', 'month' => '2026-11']))->assertInertia(fn (Assert $page) => $page->where('total', '20000'));
    $this->get(route('expenses.index', ['period' => 'today']))->assertInertia(fn (Assert $page) => $page->where('total', '50000'));
    $this->get(route('expenses.index', ['period' => 'yesterday']))->assertInertia(fn (Assert $page) => $page->where('total', '30000'));
    $this->get(route('expenses.index', ['period' => 'custom', 'from' => '2026-12-01', 'to' => '2026-12-29']))->assertInertia(fn (Assert $page) => $page->where('total', '30000'));
    $this->get(route('expenses.index', ['period' => 'all', 'search' => 'nothing']))->assertInertia(fn (Assert $page) => $page->where('total', '0'));
});

function expenseSetup(): array
{
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $other = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $home->users()->attach($member, ['role' => 'member']);
    $other->users()->attach($outsider, ['role' => 'owner']);
    $category = Category::create(['household_id' => $home->id, 'name' => 'Food']);
    $otherCategory = Category::create(['household_id' => $other->id, 'name' => 'Other food']);

    return [$home, $other, $owner, $member, $outsider, $category, $otherCategory];
}

function expenseInput(Category $category, User $payer): array
{
    $item = ExpenseItem::firstOrCreate(['household_id' => $category->household_id, 'name_key' => 'lunch'], ['name' => 'Lunch']);

    return ['expense_item_id' => $item->id, 'category_id' => $category->id, 'payer_id' => $payer->id, 'amount' => '25000', 'expense_date' => '2026-12-30', 'description' => 'Lunch', 'notes' => 'Together'];
}

test('household members can create and edit expenses and the list reports totals', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('expenses.store'), expenseInput($category, $owner))->assertRedirect();
    $expense = Expense::firstOrFail();
    expect($expense->currency)->toBe('UGX');
    $this->put(route('expenses.update', $expense), [...expenseInput($category, $member), 'amount' => '50000'])->assertRedirect();
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->component('Expenses')->where('total', '50000')->has('expenses.data', 1));
    $this->get(route('expenses.index', ['search' => 'missing']))->assertInertia(fn (Assert $page) => $page->where('total', '0')->has('expenses.data', 0));
});

test('expenses reject invalid money and cross household references and access', function () {
    [$home, $other, $owner, $member, $outsider, $category, $otherCategory] = expenseSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '2.50'])->assertSessionHasErrors('amount');
    $this->post(route('expenses.store'), expenseInput($otherCategory, $outsider))->assertSessionHasErrors('expense_item_id');
    $foreign = Expense::create([...expenseInput($otherCategory, $outsider), 'household_id' => $other->id, 'created_by' => $outsider->id, 'currency' => 'UGX']);
    $this->put(route('expenses.update', $foreign), expenseInput($category, $member))->assertNotFound();
    $this->delete(route('expenses.destroy', $foreign))->assertNotFound();
});

test('members can trash and restore while only owners can permanently delete and all transitions are audited', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $item = Expense::create([...expenseInput($category, $owner), 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->delete(route('expenses.destroy', $item))->assertRedirect();
    $this->assertSoftDeleted('expenses', ['id' => $item->id]);
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('total', '0')->has('expenses.data', 0));
    $this->get(route('trash.index'))->assertInertia(fn (Assert $page) => $page->component('Trash')->has('trashed.data', 1));
    $this->delete(route('expenses.force-delete', $item->id), ['confirmation' => true])->assertForbidden();
    $this->post(route('expenses.restore', $item->id))->assertRedirect();
    $this->assertDatabaseHas('expenses', ['id' => $item->id, 'deleted_at' => null]);
    $this->delete(route('expenses.destroy', $item))->assertRedirect();
    $this->actingAs($owner)->delete(route('expenses.force-delete', $item->id), [])->assertSessionHasErrors('confirmation');
    $this->delete(route('expenses.force-delete', $item->id), ['confirmation' => true])->assertRedirect();
    $this->assertDatabaseMissing('expenses', ['id' => $item->id]);
    expect(DB::table('expense_audit_events')->where('expense_id', $item->id)->pluck('action')->all())->toBe(['trashed', 'restored', 'trashed', 'permanently_deleted']);
});

test('dashboard aggregates only active selected household expenses within the inclusive period', function () {
    [$home, $other, $owner, $member, $outsider, $category, $otherCategory] = expenseSetup();
    $transport = Category::create(['household_id' => $home->id, 'name' => 'Transport']);
    Expense::create([...expenseInput($category, $owner), 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    Expense::create([...expenseInput($transport, $owner), 'amount' => '10000', 'description' => 'Bus', 'expense_date' => '2026-12-01', 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    Expense::create([...expenseInput($category, $owner), 'amount' => '999', 'expense_date' => '2026-11-30', 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    Expense::create([...expenseInput($otherCategory, $outsider), 'amount' => '9999', 'household_id' => $other->id, 'created_by' => $outsider->id, 'currency' => 'UGX']);
    $trashed = Expense::create([...expenseInput($category, $owner), 'amount' => '888', 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    $trashed->delete();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-30']))
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard')->where('total', '35000')->where('expenseCount', 2)->has('breakdown', 2)->where('breakdown.0.name', 'Lunch')->where('breakdown.0.total', '25000')->has('recentExpenses', 2));
    $this->get(route('dashboard', ['from' => '2026-12-31', 'to' => '2026-12-01']))->assertSessionHasErrors('to');
});

test('amounts are positive whole units within precision and returned as exact strings', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    foreach (['0', '-1000', '10.50', '1,000', '1000000000000000'] as $invalid) {
        $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => $invalid])->assertSessionHasErrors('amount');
    }
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '123456789012345'])->assertRedirect();
    $this->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('expenses.data.0.amount', '123456789012345'));
});

test('expenses require a selected item from the current household', function () {
    [$home, $other, $owner, $member, $outsider] = expenseSetup();
    $local = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $foreign = ExpenseItem::create(['household_id' => $other->id, 'name' => 'Other', 'name_key' => 'other']);
    $input = ['payer_id' => $owner->id, 'amount' => '1200', 'expense_date' => '2026-12-30'];
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('expenses.store'), $input)->assertSessionHasErrors('expense_item_id');
    $this->post(route('expenses.store'), [...$input, 'expense_item_id' => $foreign->id])->assertSessionHasErrors('expense_item_id');
    $this->post(route('expenses.store'), [...$input, 'expense_item_id' => $local->id])->assertRedirect();
    $this->assertDatabaseHas('expenses', ['household_id' => $home->id, 'description' => 'Water', 'expense_item_id' => $local->id]);
});

test('typed expense item names create a new item or reuse an existing household item', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    $input = ['expense_item_name' => '  Electricity  ', 'amount' => '1200', 'expense_date' => '2026-12-30'];

    $this->post(route('expenses.store'), $input)->assertRedirect();
    $item = ExpenseItem::where('household_id', $home->id)->where('name_key', 'electricity')->firstOrFail();
    $this->assertDatabaseHas('expenses', ['household_id' => $home->id, 'expense_item_id' => $item->id, 'description' => 'Electricity']);

    $this->post(route('expenses.store'), [...$input, 'expense_item_name' => 'ELECTRICITY'])->assertRedirect();
    expect(ExpenseItem::where('household_id', $home->id)->count())->toBe(1)
        ->and(Expense::where('household_id', $home->id)->where('expense_item_id', $item->id)->count())->toBe(2);
});

test('legacy expenses without a name retain their category as a fallback in lists, dashboard and trash', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $item = Expense::create([...expenseInput($category, $owner), 'description' => null, 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->get(route('expenses.index'))->assertInertia(fn (Assert $page) => $page->where('expenses.data.0.item_name', 'Food'));
    $this->get(route('expenses.index', ['search' => 'Food']))->assertInertia(fn (Assert $page) => $page->has('expenses.data', 1));
    $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertInertia(fn (Assert $page) => $page->where('breakdown.0.name', 'Food')->where('recentExpenses.0.item_name', 'Food'));
    $this->delete(route('expenses.destroy', $item))->assertRedirect();
    $this->get(route('trash.index'))->assertInertia(fn (Assert $page) => $page->where('trashed.data.0.item_name', 'Food'));
});

test('managed items are scoped and item deletion and rename protect expense history', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($member)->withSession(['household_id' => $home->id])->post(route('items.store'), ['name' => 'Electricity'])->assertRedirect();
    $item = ExpenseItem::where('household_id', $home->id)->where('name_key', 'electricity')->firstOrFail();
    $this->post(route('items.store'), ['name' => 'ELECTRICITY'])->assertSessionHasErrors('name');
    $foreign = ExpenseItem::create(['household_id' => $other->id, 'name' => 'Private', 'name_key' => 'private']);
    $this->put(route('items.update', $foreign), ['name' => 'No'])->assertNotFound();
    $this->get(route('items.index'))->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.name', 'Electricity'));
    $expense = Expense::create([...expenseInput($category, $owner), 'expense_item_id' => $item->id, 'description' => 'Electricity', 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX']);
    $expense->delete();
    $this->delete(route('items.destroy', $item))->assertSessionHasErrors('item');
    $this->put(route('items.update', $item), ['name' => 'Power'])->assertRedirect();
    expect(Expense::withTrashed()->findOrFail($expense->id)->item_name)->toBe('Power');
});

test('USD expenses use exact cents and reject invalid precision', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $home->update(['currency' => 'USD']);
    $input = expenseInput($category, $owner);
    $this->actingAs($member)->withSession(['household_id' => $home->id]);
    foreach (['0', '0.00', '-1', '1.234', '10000000000000.00', '1,000.00'] as $invalid) {
        $this->post(route('expenses.store'), [...$input, 'amount' => $invalid])->assertSessionHasErrors('amount');
    }
    $this->post(route('expenses.store'), [...$input, 'amount' => '12.50'])->assertRedirect();
    $expense = Expense::where('household_id', $home->id)->firstOrFail();
    expect($expense->amount)->toBe('1250')->and($expense->currency)->toBe('USD');
    $this->put(route('expenses.update', $expense), [...$input, 'amount' => '0.01'])->assertRedirect();
    expect($expense->fresh()->amount)->toBe('1');
    $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertInertia(fn (Assert $page) => $page->where('total', '1')->where('currentHousehold.currency', 'USD'));
});

test('only the owner can change currency and conversion records active and trashed expenses', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $payload = ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'USD', 'expense_count' => 2];
    $this->actingAs($member)->withSession(['household_id' => $home->id])->patch(route('currency.update'), $payload)->assertForbidden();
    $this->actingAs($owner)->patch(route('currency.update'), [...$payload, 'currency' => 'ZZZ'])->assertSessionHasErrors('currency');
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '10000'])->assertRedirect();
    $first = Expense::where('household_id', $home->id)->firstOrFail();
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '2500'])->assertRedirect();
    $second = Expense::where('household_id', $home->id)->whereKeyNot($first->id)->firstOrFail();
    $this->delete(route('expenses.destroy', $second))->assertRedirect();
    $this->patch(route('currency.update'), $payload)->assertSessionHasErrors('confirmation');
    $this->patch(route('currency.update'), [...$payload, 'confirmation' => true, 'rate' => '0.00025'])->assertRedirect(route('currency.edit'));
    expect($home->fresh()->currency)->toBe('USD');
    expect($first->fresh()->amount)->toBe('250')->and($first->fresh()->currency)->toBe('USD');
    expect(Expense::withTrashed()->findOrFail($second->id)->amount)->toBe('63');
    $this->assertDatabaseHas('currency_conversion_entries', ['expense_id' => $second->id, 'old_amount' => 2500, 'new_amount' => 63, 'was_trashed' => true]);
    $this->post(route('expenses.restore', $second->id))->assertRedirect();
    $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertInertia(fn (Assert $page) => $page->where('total', '313')->where('currentHousehold.currency', 'USD'));
    $this->patch(route('currency.update'), ['household_id' => $home->id, 'source_currency' => 'USD', 'currency' => 'UGX', 'expense_count' => 2, 'rate' => '4000', 'confirmation' => true])->assertRedirect();
    expect($first->fresh()->amount)->toBe('10000')->and($second->fresh()->amount)->toBe('2520');
});

test('invalid rates or unsafe converted amounts roll back the entire conversion', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '10000'])->assertRedirect();
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '1'])->assertRedirect();
    $payload = ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'USD', 'expense_count' => 2, 'confirmation' => true];
    foreach (['0', '-1', '1e3', '0.0000000000001', '999999999999'] as $rate) {
        $this->patch(route('currency.update'), [...$payload, 'rate' => $rate])->assertSessionHasErrors('rate');
    }
    $this->patch(route('currency.update'), [...$payload, 'rate' => '0.00001'])->assertSessionHasErrors('rate');
    expect($home->fresh()->currency)->toBe('UGX');
    expect(Expense::where('household_id', $home->id)->orderBy('id')->pluck('amount')->all())->toBe(['10000', '1']);
    expect(DB::table('currency_conversions')->count())->toBe(0);
    $this->patch(route('currency.update'), [...$payload, 'expense_count' => 1, 'rate' => '1'])->assertSessionHasErrors('currency');
    $this->patch(route('currency.update'), [...$payload, 'household_id' => $other->id, 'rate' => '1'])->assertSessionHasErrors('currency');
    $this->patch(route('currency.update'), [...$payload, 'source_currency' => 'USD', 'rate' => '1'])->assertSessionHasErrors('currency');
});

test('an owner can change currency without a rate before recording expenses', function () {
    [$home, $other, $owner] = expenseSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id])->patch(route('currency.update'), ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'USD', 'expense_count' => 0])->assertRedirect();
    expect($home->fresh()->currency)->toBe('USD');
});

test('brick currency definitions validate zero, two and three decimal currencies exactly', function () {
    expect(MoneyAmount::toMinor('1234', 'JPY'))->toBe('1234');
    expect(MoneyAmount::toMinor('1.0', 'JPY'))->toBeNull();
    expect(MoneyAmount::toMinor('1.23', 'EUR'))->toBe('123');
    expect(MoneyAmount::toMinor('1.234', 'EUR'))->toBeNull();
    expect(MoneyAmount::toMinor('1.234', 'KWD'))->toBe('1234');
    expect(MoneyAmount::toMinor('0.001', 'KWD'))->toBe('1');
    expect(MoneyAmount::toMinor('1.2345', 'KWD'))->toBeNull();
    expect(MoneyAmount::toMinor('0', 'KWD'))->toBeNull();
    expect(MoneyAmount::toMinor('1', 'ZZZ'))->toBeNull();
});

test('conversions respect currency minor units and preserve per-expense audit', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id]);
    $this->post(route('expenses.store'), [...expenseInput($category, $owner), 'amount' => '10000'])->assertRedirect();
    $this->patch(route('currency.update'), ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'KWD', 'expense_count' => 1, 'rate' => '0.0001', 'confirmation' => true])->assertRedirect();
    $expense = Expense::where('household_id', $home->id)->firstOrFail();
    expect($expense->currency)->toBe('KWD')->and($expense->amount)->toBe('1000');
    $this->assertDatabaseHas('currency_conversion_entries', ['expense_id' => $expense->id, 'old_amount' => 10000, 'new_amount' => 1000]);
    $this->put(route('expenses.update', $expense), [...expenseInput($category, $owner), 'amount' => '1.234'])->assertRedirect();
    expect($expense->fresh()->amount)->toBe('1234');
    $this->put(route('expenses.update', $expense), [...expenseInput($category, $owner), 'amount' => '1.2345'])->assertSessionHasErrors('amount');
    expect($expense->fresh()->amount)->toBe('1234');
});

test('currency settings expose current brick currencies and accept additional ISO currencies', function () {
    [$home, $other, $owner] = expenseSetup();
    $this->actingAs($owner)->withSession(['household_id' => $home->id])->get(route('currency.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('currencies.0.code', 'UGX')->where('currencies.0.fractionDigits', 0)->where('currencies.1.code', 'USD')->where('currencies.1.fractionDigits', 2));
    $this->patch(route('currency.update'), ['household_id' => $home->id, 'source_currency' => 'UGX', 'currency' => 'GBP', 'expense_count' => 0])->assertRedirect();
    expect($home->fresh()->currency)->toBe('GBP');
});

test('creating an expense item from the expense form returns to the filtered view and selects it', function () {
    [$home, $other, $owner, $member] = expenseSetup();
    $url = route('expenses.index', ['period' => 'all', 'search' => 'elec']);
    $this->actingAs($member)->withSession(['household_id' => $home->id])->from($url)
        ->post(route('items.store'), ['name' => 'Electricity', 'return_to' => 'expenses'])
        ->assertRedirect($url);
    $item = ExpenseItem::where('household_id', $home->id)->where('name', 'Electricity')->firstOrFail();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Expenses')
        ->where('createdExpenseItemId', $item->id)
        ->has('items', 1)->where('items.0.name', 'Electricity'));
    $this->from($url)->post(route('items.store'), ['name' => 'ELECTRICITY', 'return_to' => 'expenses'])
        ->assertSessionHasErrors('name');
    expect(ExpenseItem::where('household_id', $home->id)->count())->toBe(1);
});

test('changing the item on one expense leaves other expenses unchanged', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $original = expenseInput($category, $owner);
    $alternate = ExpenseItem::create(['household_id' => $home->id, 'name' => 'Water', 'name_key' => 'water']);
    $base = [...$original, 'household_id' => $home->id, 'created_by' => $owner->id, 'currency' => 'UGX'];
    $first = Expense::create($base);
    $second = Expense::create($base);
    $this->actingAs($member)->withSession(['household_id' => $home->id])
        ->put(route('expenses.update', $first), [...$original, 'expense_item_id' => $alternate->id])->assertRedirect();
    $this->assertDatabaseHas('expenses', ['id' => $first->id, 'expense_item_id' => $alternate->id, 'description' => 'Water']);
    $this->assertDatabaseHas('expenses', ['id' => $second->id, 'expense_item_id' => $original['expense_item_id'], 'description' => 'Lunch']);
});

test('the signed-in household member is recorded as payer and editing preserves the original payer', function () {
    [$home, $other, $owner, $member, $outsider, $category] = expenseSetup();
    $input = expenseInput($category, $owner);
    $this->actingAs($member)->withSession(['household_id' => $home->id])
        ->post(route('expenses.store'), [...$input, 'payer_id' => $outsider->id])->assertRedirect();
    $expense = Expense::where('household_id', $home->id)->firstOrFail();
    expect($expense->payer_id)->toBe($member->id)->and($expense->created_by)->toBe($member->id);
    $this->actingAs($owner)->put(route('expenses.update', $expense), [...$input, 'payer_id' => $owner->id])->assertRedirect();
    expect($expense->fresh()->payer_id)->toBe($member->id);
});
