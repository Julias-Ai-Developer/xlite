<?php

use App\Models\Expense;
use App\Models\ExpenseItem;
use App\Models\Household;
use App\Models\User;

function offlineFixture(): array
{
    $user = User::factory()->create();
    $household = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $household->users()->attach($user, ['role' => 'member']);
    $item = ExpenseItem::create(['household_id' => $household->id, 'name' => 'Water', 'name_key' => 'water']);
    $entry = ['id' => 'a2e49d85-09e4-4e22-8e4f-c3ec78e17900', 'user_id' => $user->id, 'household_id' => $household->id, 'expense_item_id' => $item->id, 'currency' => 'UGX', 'amount' => '20000', 'expense_date' => '2026-12-30', 'notes' => 'Offline'];

    return [$user, $household, $item, $entry];
}

test('offline entries sync once even after retry and preserve the original payer', function () {
    [$user, $household, $item, $entry] = offlineFixture();
    $this->actingAs($user)->getJson('/offline-expenses/context')->assertOk()->assertJsonPath('households.0.id', $household->id);
    $this->postJson('/offline-expenses', $entry)->assertOk();
    $this->postJson('/offline-expenses', $entry)->assertOk();
    expect(Expense::count())->toBe(1);
    $this->assertDatabaseHas('expenses', ['household_id' => $household->id, 'payer_id' => $user->id, 'amount' => '20000']);
});

test('sync rejects another account, removed access, invalid items and changed currency', function () {
    [$user, $household, $item, $entry] = offlineFixture();
    $other = User::factory()->create();
    $this->actingAs($other)->postJson('/offline-expenses', $entry)->assertForbidden();
    $this->actingAs($user)->postJson('/offline-expenses', [...$entry, 'expense_item_id' => 999999])->assertStatus(422);
    $household->update(['currency' => 'USD']);
    $this->postJson('/offline-expenses', $entry)->assertStatus(409);
    $household->update(['currency' => 'UGX']);
    $household->users()->updateExistingPivot($user->id, ['permissions' => '[]']);
    $this->postJson('/offline-expenses', $entry)->assertForbidden();
    expect(Expense::count())->toBe(0);
});
