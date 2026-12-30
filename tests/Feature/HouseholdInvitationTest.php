<?php

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

function invitationHousehold(): array
{
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $household = Household::create(['name' => 'Family', 'currency' => 'UGX']);
    $household->users()->attach($owner, ['role' => 'owner']);
    $household->users()->attach($member, ['role' => 'member']);

    return [$household, $owner, $member, $outsider];
}

function makeInvitation(Household $household, User $owner, string $token = 'secret-token'): HouseholdInvitation
{
    return HouseholdInvitation::create(['household_id' => $household->id, 'created_by' => $owner->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
}

test('only owners can create and revoke invitations', function () {
    [$household, $owner, $member, $outsider] = invitationHousehold();
    $this->actingAs($member)->post(route('invitations.store', $household))->assertForbidden();
    $this->actingAs($outsider)->post(route('invitations.store', $household))->assertForbidden();
    $this->actingAs($owner)->post(route('invitations.store', $household))->assertRedirect(route('household.settings'));
    $link = session('invitation_link');
    $invitation = HouseholdInvitation::firstOrFail();
    expect($link)->toContain('/invitations/')->and($invitation->token_hash)->toBe(hash('sha256', basename($link)));
    $this->actingAs($member)->delete(route('invitations.revoke', [$household, $invitation]))->assertForbidden();
    $this->actingAs($owner)->delete(route('invitations.revoke', [$household, $invitation]))->assertRedirect();
    expect($invitation->fresh()->revoked_at)->not->toBeNull();
    $this->get($link)->assertInertia(fn (Assert $page) => $page->component('Invitation')->where('valid', false));
});

test('invitation requires authentication and can be accepted only once', function () {
    [$household, $owner, $member, $outsider] = invitationHousehold();
    $invitation = makeInvitation($household, $owner);
    $this->get(route('invitations.show', 'secret-token'))->assertOk()->assertSessionHas('url.intended', route('invitations.show', 'secret-token'));
    $this->post(route('invitations.accept', 'secret-token'))->assertRedirect(route('login'));
    $this->actingAs($outsider)->post(route('invitations.accept', 'secret-token'))->assertRedirect(route('dashboard'));
    $this->assertDatabaseHas('household_user', ['household_id' => $household->id, 'user_id' => $outsider->id, 'role' => 'member']);
    expect($invitation->fresh()->used_at)->not->toBeNull();
    $another = User::factory()->create();
    $this->actingAs($another)->post(route('invitations.accept', 'secret-token'))->assertSessionHasErrors('invitation');
    $this->assertDatabaseMissing('household_user', ['household_id' => $household->id, 'user_id' => $another->id]);
});

test('expired and already member invitations do not add memberships or consume valid links', function () {
    [$household, $owner, $member, $outsider] = invitationHousehold();
    $expired = makeInvitation($household, $owner, 'expired');
    $expired->forceFill(['expires_at' => now()->subSecond()])->save();
    $this->actingAs($outsider)->post(route('invitations.accept', 'expired'))->assertSessionHasErrors('invitation');
    $valid = makeInvitation($household, $owner);
    $this->actingAs($member)->post(route('invitations.accept', 'secret-token'))->assertSessionHasErrors('invitation');
    expect($valid->fresh()->used_at)->toBeNull();
});

test('ownership can only be transferred by the owner to an existing member', function () {
    [$household, $owner, $member, $outsider] = invitationHousehold();
    $this->actingAs($member)->post(route('households.transfer', $household), ['user_id' => $member->id])->assertForbidden();
    $this->actingAs($owner)->post(route('households.transfer', $household), ['user_id' => $outsider->id])->assertSessionHasErrors('user_id');
    $this->post(route('households.transfer', $household), ['user_id' => $member->id])->assertRedirect(route('household.settings'));
    $this->assertDatabaseHas('household_user', ['household_id' => $household->id, 'user_id' => $owner->id, 'role' => 'member']);
    $this->assertDatabaseHas('household_user', ['household_id' => $household->id, 'user_id' => $member->id, 'role' => 'owner']);
    $this->post(route('invitations.store', $household))->assertForbidden();
    $this->actingAs($member)->post(route('invitations.store', $household))->assertRedirect();
});

test('owners cannot delete their account before transferring ownership', function () {
    [$household, $owner, $member] = invitationHousehold();
    $owner->update(['password' => Hash::make('password')]);
    $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasErrors('password');
    $this->assertDatabaseHas('users', ['id' => $owner->id]);
    $this->post(route('households.transfer', $household), ['user_id' => $member->id])->assertRedirect();
    $this->actingAs($owner)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors()->assertRedirect('/');
    $this->assertDatabaseMissing('users', ['id' => $owner->id]);
});

test('a person who created two households can still accept another invitation', function () {
    [$household, $owner, $member, $guest] = invitationHousehold();
    $this->actingAs($guest)->post(route('households.store'), ['name' => 'Created one'])->assertRedirect();
    $this->patch(route('multiple-households.update'), ['enabled' => true])->assertRedirect();
    $this->post(route('households.store'), ['name' => 'Created two'])->assertRedirect();
    $invitation = makeInvitation($household, $owner);
    $this->post(route('invitations.accept', 'secret-token'))->assertRedirect(route('dashboard'));
    $this->assertDatabaseHas('household_user', ['household_id' => $household->id, 'user_id' => $guest->id, 'role' => 'member']);
    expect($invitation->fresh()->used_at)->not->toBeNull();
});
