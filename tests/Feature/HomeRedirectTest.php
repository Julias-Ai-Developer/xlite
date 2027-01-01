<?php

use App\Models\Household;
use App\Models\User;

test('the root redirects guests directly to login', function () {
    $this->get(route('home'))->assertRedirect(route('login'));
});

test('the root opens the first allowed household module', function () {
    $user = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($user, ['role' => 'member', 'modules' => json_encode(['expenses']), 'permissions' => json_encode([])]);
    $this->actingAs($user)->withSession(['household_id' => $home->id])->get(route('home'))->assertRedirect(route('expenses.index'));
});

test('the root sends users without a household to setup and administrators to their list', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('home'))->assertRedirect(route('household.settings'));
    $admin = User::factory()->create();
    $admin->forceFill(['is_system_admin' => true])->save();
    $this->actingAs($admin)->get(route('home'))->assertRedirect(route('admin.households.index'));
});

test('members with no visible modules go to their profile', function () {
    $user = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($user, ['role' => 'member', 'modules' => json_encode([]), 'permissions' => json_encode([])]);
    $this->actingAs($user)->withSession(['household_id' => $home->id])->get(route('home'))->assertRedirect(route('profile.edit'));
});
