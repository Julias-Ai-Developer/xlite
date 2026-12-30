<?php

use App\Models\Household;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->withoutVite());

test('a user can create a household and becomes its owner', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('households.store'), ['name' => 'Home'])->assertRedirect(route('household.settings'));
    $household = Household::where('name', 'Home')->firstOrFail();
    expect($household->currency)->toBe('UGX');
    $this->assertDatabaseHas('household_user', ['user_id' => $user->id, 'household_id' => $household->id, 'role' => 'owner']);
    expect(session('household_id'))->toBe($household->id);
});

test('a user may select only a household they belong to', function () {
    $user = User::factory()->create();
    $allowed = Household::create(['name' => 'Allowed', 'currency' => 'UGX']);
    $other = Household::create(['name' => 'Other', 'currency' => 'UGX']);
    $allowed->users()->attach($user, ['role' => 'member']);
    $this->actingAs($user)->post(route('households.select', $allowed))->assertRedirect(route('dashboard'));
    expect(session('household_id'))->toBe($allowed->id);
    $this->post(route('households.select', $other))->assertForbidden();
    expect(session('household_id'))->toBe($allowed->id);
});

test('household creation requires a name and authentication', function () {
    $this->post(route('households.store'), ['name' => 'Home'])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post(route('households.store'), ['name' => ''])->assertSessionHasErrors('name');
});

test('a user may create at most two households even after ownership transfer', function () {
    $user = User::factory()->create();
    $recipient = User::factory()->create();
    $this->actingAs($user)->post(route('households.store'), ['name' => 'First'])->assertRedirect();
    $first = Household::where('name', 'First')->firstOrFail();
    $first->users()->attach($recipient, ['role' => 'member']);
    $this->post(route('households.transfer', $first), ['user_id' => $recipient->id])->assertRedirect();
    $this->patch(route('multiple-households.update'), ['enabled' => true])->assertRedirect();
    $this->post(route('households.store'), ['name' => 'Second'])->assertRedirect();
    $this->post(route('households.store'), ['name' => 'Third'])->assertSessionHasErrors('name');
    expect(Household::where('created_by', $user->id)->count())->toBe(2);
    $this->assertDatabaseMissing('households', ['name' => 'Third']);
});

test('joined households do not count against the creation limit', function () {
    $user = User::factory()->create();
    foreach (['One', 'Two', 'Three'] as $name) {
        $joined = Household::create(['name' => $name, 'currency' => 'UGX']);
        $joined->users()->attach($user, ['role' => 'member']);
    }
    $this->actingAs($user)->post(route('households.store'), ['name' => 'Created'])->assertRedirect();
    $this->assertDatabaseHas('households', ['name' => 'Created', 'created_by' => $user->id]);
});

test('multiple households is off by default and enabling it allows a second creation', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('households.store'), ['name' => 'First'])->assertRedirect();
    $this->get(route('multiple-households.edit'))->assertInertia(fn (AssertableInertia $page) => $page->component('settings/MultipleHouseholds')->where('enabled', false)->where('createdHouseholdCount', 1));
    $this->post(route('households.store'), ['name' => 'Blocked'])->assertSessionHasErrors('name');
    $this->assertDatabaseMissing('households', ['name' => 'Blocked']);
    $this->patch(route('multiple-households.update'), ['enabled' => true])->assertRedirect(route('multiple-households.edit'));
    $this->post(route('households.store'), ['name' => 'Second', 'return_to' => 'multiple'])->assertRedirect(route('multiple-households.edit'));
    $this->actingAs($user->fresh());
    $this->get(route('multiple-households.edit'))->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', true)->where('createdHouseholdCount', 2));
    $this->patch(route('multiple-households.update'), ['enabled' => false])->assertRedirect();
    expect($user->fresh()->households()->count())->toBe(2);
    $first = Household::where('name', 'First')->firstOrFail();
    $this->post(route('households.select', $first))->assertRedirect(route('dashboard'));
});

test('multiple household settings require authentication and a boolean value', function () {
    $this->get(route('multiple-households.edit'))->assertRedirect(route('login'));
    $user = User::factory()->create();
    $this->actingAs($user)->patch(route('multiple-households.update'), ['enabled' => 'invalid'])->assertSessionHasErrors('enabled');
    expect($user->fresh()->multiple_households_enabled)->toBeFalse();
});
