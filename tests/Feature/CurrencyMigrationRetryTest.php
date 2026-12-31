<?php

use App\Models\Household;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function conversionMigration(): object
{
    return require database_path('migrations/2026_12_30_000008_create_currency_conversion_audit.php');
}

test('a partial currency audit migration resumes without deleting existing history', function () {
    $owner = User::factory()->create();
    $home = Household::create(['name' => 'Home', 'currency' => 'UGX']);
    $conversionId = DB::table('currency_conversions')->insertGetId(['household_id' => $home->id, 'actor_id' => $owner->id, 'from_currency' => 'UGX', 'to_currency' => 'USD', 'exchange_rate' => '0.01', 'expense_count' => 1, 'created_at' => now()]);
    DB::table('currency_conversion_entries')->insert(['currency_conversion_id' => $conversionId, 'expense_id' => 123, 'old_amount' => '1000', 'new_amount' => '1000', 'was_trashed' => false]);
    Schema::table('currency_conversion_entries', fn (Blueprint $table) => $table->dropUnique('conversion_expense_unique'));
    expect(Schema::hasIndex('currency_conversion_entries', ['currency_conversion_id', 'expense_id'], 'unique'))->toBeFalse();
    conversionMigration()->up();
    expect(Schema::hasIndex('currency_conversion_entries', ['currency_conversion_id', 'expense_id'], 'unique'))->toBeTrue();
    $this->assertDatabaseHas('currency_conversion_entries', ['currency_conversion_id' => $conversionId, 'expense_id' => 123, 'old_amount' => '1000']);
    conversionMigration()->up();
    expect(DB::table('currency_conversions')->count())->toBe(1)->and(DB::table('currency_conversion_entries')->count())->toBe(1);
});

test('retry refuses a table with an unexpected schema without replacing it', function () {
    Schema::drop('currency_conversion_entries');
    Schema::create('currency_conversion_entries', function (Blueprint $table) {
        $table->id();
        $table->string('unexpected');
    });
    DB::table('currency_conversion_entries')->insert(['unexpected' => 'preserve me']);
    expect(fn () => conversionMigration()->up())->toThrow(RuntimeException::class, 'unexpected schema');
    $this->assertDatabaseHas('currency_conversion_entries', ['unexpected' => 'preserve me']);
});
