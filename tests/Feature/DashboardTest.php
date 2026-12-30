<?php

use App\Models\Household;
use App\Models\User;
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
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-30 12:00:00'));
    $user = User::factory()->create();
    $household = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $household->users()->attach($user, ['role' => 'owner']);
    $base = ['household_id' => $household->id, 'created_by' => $user->id, 'currency' => 'UGX', 'description' => 'Electricity'];
    \App\Models\Expense::create([...$base, 'amount' => '1000', 'expense_date' => '2026-12-30']);
    \App\Models\Expense::create([...$base, 'amount' => '2000', 'expense_date' => '2026-12-29']);
    \App\Models\Expense::create([...$base, 'amount' => '3000', 'expense_date' => '2026-12-01']);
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
