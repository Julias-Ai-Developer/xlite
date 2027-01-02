<?php

use App\Models\Household;
use App\Models\HouseholdRole;
use App\Models\User;
use App\Support\HouseholdPermissions;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutVite());

test('migration assigns separate named roles while preserving legacy access and item scopes', function () {
    $owner = User::factory()->create();
    $first = User::factory()->create(['name' => 'Alex']);
    $second = User::factory()->create(['name' => 'Alex']);
    $alreadyAssigned = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $home->users()->attach($first, ['role' => 'member', 'modules' => json_encode(['expenses']), 'permissions' => json_encode(['expense_create']), 'allowed_item_ids' => json_encode([3])]);
    $home->users()->attach($second, ['role' => 'member', 'modules' => null, 'permissions' => null]);
    $collision = HouseholdRole::create(['household_id' => $home->id, 'name' => 'Member - Alex ('.$first->id.')', 'modules' => ['dashboard'], 'permissions' => []]);
    $existing = HouseholdRole::create(['household_id' => $home->id, 'name' => 'Viewer', 'modules' => ['dashboard'], 'permissions' => []]);
    $home->users()->attach($alreadyAssigned, ['role' => 'member', 'household_role_id' => $existing->id]);
    $migration = require database_path('migrations/2026_12_30_000014_name_existing_member_roles.php');
    $migration->up();
    $one = $home->users()->whereKey($first->id)->firstOrFail()->pivot;
    $two = $home->users()->whereKey($second->id)->firstOrFail()->pivot;
    $oneRole = HouseholdRole::findOrFail($one->household_role_id);
    $twoRole = HouseholdRole::findOrFail($two->household_role_id);
    expect($oneRole->id)->not->toBe($twoRole->id)
        ->and($oneRole->name)->toContain('Alex')
        ->and($oneRole->id)->not->toBe($collision->id)
        ->and($twoRole->name)->not->toBe($oneRole->name)
        ->and($oneRole->modules)->toBe(['expenses'])
        ->and($oneRole->permissions)->toBe(['expense_create'])
        ->and(json_decode($one->allowed_item_ids, true))->toBe([3])
        ->and($twoRole->modules)->toBe(['dashboard', 'expenses', 'items', 'trash', 'household'])
        ->and($twoRole->permissions)->toBe(['expense_create', 'expense_edit', 'expense_trash', 'expense_restore', 'item_create', 'item_edit', 'item_delete']);
    expect((int) $home->users()->whereKey($alreadyAssigned->id)->firstOrFail()->pivot->household_role_id)->toBe($existing->id);
    $oneRole->update(['permissions' => []]);
    expect(HouseholdPermissions::forMember($home, $first))->toBe([])
        ->and(HouseholdPermissions::forMember($home, $second))->toBe(['expense_create', 'expense_edit', 'expense_trash', 'expense_restore', 'item_create', 'item_edit', 'item_delete']);
    $count = HouseholdRole::count();
    $migration->up();
    expect(HouseholdRole::count())->toBe($count);
});

test('new invitations without a preset role and former owners receive named roles', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $this->actingAs($owner)->post(route('invitations.store', $home))->assertRedirect();
    $token = basename(parse_url(session('invitation_link'), PHP_URL_PATH));
    $this->actingAs($member)->post(route('invitations.accept', $token))->assertRedirect();
    $memberRole = HouseholdRole::findOrFail($home->users()->whereKey($member->id)->firstOrFail()->pivot->household_role_id);
    expect($memberRole->name)->toContain('Member')->and($memberRole->modules)->toBe(HouseholdPermissions::newMemberModules());
    $this->actingAs($owner)->post(route('households.transfer', $home), ['user_id' => $member->id])->assertRedirect();
    $former = $home->users()->whereKey($owner->id)->firstOrFail()->pivot;
    $formerRole = HouseholdRole::findOrFail($former->household_role_id);
    expect($formerRole->name)->toContain('Member')->and($formerRole->permissions)->toBe(HouseholdPermissions::defaults())
        ->and($formerRole->modules)->toBe(array_keys(HouseholdPermissions::MODULES));
    expect(DB::table('household_user')->where('household_id', $home->id)->where('user_id', $member->id)->value('household_role_id'))->toBeNull();
});

test('member updates require a named role belonging to their household', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $home->users()->attach($owner, ['role' => 'owner']);
    $home->users()->attach($member, ['role' => 'member']);
    $this->actingAs($owner)->put(route('households.people.update', [$home, $member]), ['household_role_id' => null, 'allowed_item_ids' => null])->assertSessionHasErrors('household_role_id');
});
