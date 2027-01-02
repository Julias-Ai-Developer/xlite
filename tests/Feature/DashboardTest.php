<?php

use App\Models\Category;
use App\Models\Expense;
use App\Models\Household;
use App\Models\User;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $household = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $household->users()->attach($user, ['role' => 'owner']);
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('total', '0')->where('expenseCount', 0));
});

test('members must create or join a household before using spending features', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    foreach (['dashboard', 'expenses.index', 'items.index', 'trash.index'] as $route) {
        $this->get(route($route))->assertRedirect(route('household.settings'));
    }
    $this->post(route('items.store'), ['name' => 'Water'])->assertRedirect(route('household.settings'));
    $this->getJson(route('expenses.index'))->assertForbidden()->assertJsonPath('message', 'Create or join a household to continue.');
    $this->get(route('household.settings'))->assertOk();
    $this->post(route('households.store'), ['name' => 'Home'])->assertRedirect(route('household.settings'));
    $this->get(route('dashboard'))->assertOk();
});

test('dashboard period options filter totals and item breakdown by today and yesterday', function () {
    $this->travelTo(Carbon::parse('2026-12-30 12:00:00'));
    $user = User::factory()->create();
    $household = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $household->users()->attach($user, ['role' => 'owner']);
    $base = ['household_id' => $household->id, 'created_by' => $user->id, 'currency' => 'UGX', 'description' => 'Electricity'];
    Expense::create([...$base, 'amount' => '1000', 'expense_date' => '2026-12-30']);
    Expense::create([...$base, 'amount' => '2000', 'expense_date' => '2026-12-29']);
    Expense::create([...$base, 'amount' => '3000', 'expense_date' => '2026-12-01']);
    $this->actingAs($user)->withSession(['household_id' => $household->id]);
    $this->get(route('dashboard', ['period' => 'today']))->assertInertia(fn (Assert $page) => $page
        ->where('period.preset', 'today')->where('period.from', '2026-12-30')->where('period.to', '2026-12-30')
        ->where('total', '1000')->where('expenseCount', 1)->where('breakdown.0.total', '1000')->has('recentExpenses', 1));
    $this->get(route('dashboard', ['period' => 'yesterday']))->assertInertia(fn (Assert $page) => $page
        ->where('period.preset', 'yesterday')->where('period.from', '2026-12-29')->where('period.to', '2026-12-29')
        ->where('total', '2000')->where('expenseCount', 1)->where('breakdown.0.total', '2000')->has('recentExpenses', 1));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('period.preset', 'month')->where('total', '6000'));
    $this->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-29']))->assertInertia(fn (Assert $page) => $page->where('period.preset', 'custom')->where('total', '5000'));
});

test('dashboard groups repeated items and legacy fallbacks within the selected household and dates', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $foreign = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $home->users()->attach($user, ['role' => 'owner']);
    $foreign->users()->attach($other, ['role' => 'owner']);
    $category = Category::create(['household_id' => $home->id, 'name' => 'Legacy food']);
    $base = ['household_id' => $home->id, 'created_by' => $user->id, 'currency' => 'UGX', 'expense_date' => '2026-12-15'];
    Expense::create([...$base, 'description' => 'Milk', 'amount' => '1000']);
    Expense::create([...$base, 'description' => 'Milk', 'amount' => '250']);
    Expense::create([...$base, 'description' => null, 'category_id' => $category->id, 'amount' => '200']);
    Expense::create([...$base, 'description' => null, 'amount' => '300']);
    $trashed = Expense::create([...$base, 'description' => 'Milk', 'amount' => '999']);
    $trashed->delete();
    Expense::create([...$base, 'household_id' => $foreign->id, 'created_by' => $other->id, 'description' => 'Milk', 'amount' => '9000']);
    $this->actingAs($user)->withSession(['household_id' => $home->id])
        ->get(route('dashboard', ['from' => '2026-12-01', 'to' => '2026-12-31']))
        ->assertInertia(fn (Assert $page) => $page->where('total', '1750')->where('expenseCount', 4)
            ->has('breakdown', 3)->where('breakdown.0.name', 'Milk')->where('breakdown.0.total', '1250')
            ->where('breakdown.1.name', 'Unnamed expense')->where('breakdown.1.total', '300')
            ->where('breakdown.2.name', 'Legacy food')->where('breakdown.2.total', '200'));
});

test('dashboard shows three highest spending items and three latest expenses without limiting totals', function () {
    $this->withoutVite();
    $this->travelTo(Carbon::parse('2027-01-15 12:00:00'));
    $user = User::factory()->create();
    $household = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $household->users()->attach($user, ['role' => 'owner']);
    $expenses = [];
    for ($i = 1; $i <= 8; $i++) {
        $expenses[] = Expense::create(['household_id' => $household->id, 'created_by' => $user->id, 'currency' => 'UGX', 'expense_date' => '2027-01-02', 'description' => 'Item '.$i, 'amount' => (string) ($i * 100)]);
    }
    $this->actingAs($user)->withSession(['household_id' => $household->id])->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('total', '3600')->where('expenseCount', 8)
            ->has('breakdown', 3)->where('breakdown.0.name', 'Item 8')->where('breakdown.2.name', 'Item 6')
            ->has('recentExpenses', 3)->where('recentExpenses.0.id', $expenses[7]->id)->where('recentExpenses.2.id', $expenses[5]->id));
});
