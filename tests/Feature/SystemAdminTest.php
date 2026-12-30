<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('the welcome page does not expose household listings', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->component('Welcome')->missing('clients'));
});

test('household creation cannot grant system administrator privileges', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('households.store'), ['name' => 'Home', 'is_system_admin' => true])->assertRedirect();
    expect($user->fresh()->is_system_admin)->toBeFalse();
});

test('system administrator command refuses noninteractive use', function () {
    $this->artisan('xlite:create-system-admin', ['--no-interaction' => true])->assertFailed();
    expect(User::where('is_system_admin', true)->exists())->toBeFalse();
});

test('administrator command creates a verified admin with a hashed password', function () {
    $this->artisan('xlite:create-system-admin')
        ->expectsQuestion('Name', 'System Admin')
        ->expectsQuestion('Email address', 'admin@example.com')
        ->expectsQuestion('Password', 'good-password-123')
        ->expectsQuestion('Confirm password', 'good-password-123')
        ->assertSuccessful();
    $user = User::where('email', 'admin@example.com')->firstOrFail();
    expect($user->is_system_admin)->toBeTrue();
    expect($user->email_verified_at)->not->toBeNull();
    expect(Hash::check('good-password-123', $user->password))->toBeTrue();
});

test('administrator command rejects mismatched passwords and existing accounts', function () {
    $existing = User::factory()->create(['email' => 'existing@example.com']);
    $this->artisan('xlite:create-system-admin')
        ->expectsQuestion('Name', 'Admin')
        ->expectsQuestion('Email address', 'existing@example.com')
        ->expectsQuestion('Password', 'good-password-123')
        ->expectsQuestion('Confirm password', 'different-password-123')
        ->assertFailed();
    expect($existing->fresh()->is_system_admin)->toBeFalse();
});

test('a system administrator without a household can see registered household names and owners', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_system_admin' => true])->save();
    $owner = User::factory()->create(['name' => 'Household Owner']);
    $member = User::factory()->create(['name' => 'Private Member']);
    $household = \App\Models\Household::create(['name' => 'A Home', 'currency' => 'UGX', 'created_by' => $owner->id]);
    $household->users()->attach($owner, ['role' => 'owner']);
    $household->users()->attach($member, ['role' => 'member']);
    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('admin.households.index'));
    $this->get(route('admin.households.index'))->assertInertia(fn (Assert $page) => $page
        ->component('admin/Households')->has('households.data', 1)
        ->where('households.data.0.name', 'A Home')
        ->where('households.data.0.owner', 'Household Owner')
        ->missing('households.data.0.users')->missing('households.data.0.expenses'));
    $this->post(route('households.select', $household))->assertForbidden();
});

test('registered household list is restricted to system administrators', function () {
    $this->get(route('admin.households.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.households.index'))->assertForbidden();
});
