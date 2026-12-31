<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasConversions = Schema::hasTable('currency_conversions');
        $hasEntries = Schema::hasTable('currency_conversion_entries');

        if ($hasEntries && ! $hasConversions) {
            throw new RuntimeException('Cannot safely resume the currency conversion migration: entries exist without the conversions table. Inspect the schema and backup first.');
        }

        if (! $hasConversions) {
            Schema::create('currency_conversions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('household_id')->constrained()->cascadeOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('from_currency', 3);
                $table->string('to_currency', 3);
                $table->string('exchange_rate', 25);
                $table->unsignedInteger('expense_count');
                $table->timestamp('created_at');
            });
        } else {
            $this->requireExistingTable('currency_conversions', [
                'id', 'household_id', 'actor_id', 'from_currency', 'to_currency', 'exchange_rate', 'expense_count', 'created_at',
            ], [
                ['household_id', 'households', 'cascade'],
                ['actor_id', 'users', 'set null'],
            ]);
        }

        if (! $hasEntries) {
            Schema::create('currency_conversion_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('currency_conversion_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('expense_id');
                $table->decimal('old_amount', 15, 0);
                $table->decimal('new_amount', 15, 0);
                $table->boolean('was_trashed');
                $table->unique(['currency_conversion_id', 'expense_id'], 'conversion_expense_unique');
            });
        } else {
            $this->requireExistingTable('currency_conversion_entries', [
                'id', 'currency_conversion_id', 'expense_id', 'old_amount', 'new_amount', 'was_trashed',
            ], [
                ['currency_conversion_id', 'currency_conversions', 'cascade'],
            ]);

            if (! Schema::hasIndex('currency_conversion_entries', ['currency_conversion_id', 'expense_id'], 'unique')) {
                if (Schema::hasIndex('currency_conversion_entries', 'conversion_expense_unique')) {
                    throw new RuntimeException('Cannot safely resume the currency conversion migration: the expected index name is already used by a different index. Inspect the schema first.');
                }
                Schema::table('currency_conversion_entries', function (Blueprint $table) {
                    $table->unique(['currency_conversion_id', 'expense_id'], 'conversion_expense_unique');
                });
            }
        }
    }

    /**
     * @param  list<string>  $columns
     * @param  list<array{string, string, string}>  $foreignKeys
     */
    private function requireExistingTable(string $table, array $columns, array $foreignKeys): void
    {
        if (! Schema::hasColumns($table, $columns) || ! Schema::hasIndex($table, ['id'], 'primary')) {
            throw new RuntimeException("Cannot safely resume the currency conversion migration: {$table} has an unexpected schema. Inspect it before retrying.");
        }

        $existing = Schema::getForeignKeys($table);
        foreach ($foreignKeys as [$column, $foreignTable, $onDelete]) {
            $found = false;
            foreach ($existing as $key) {
                if ($key['columns'] === [$column] && $key['foreign_table'] === $foreignTable && $key['foreign_columns'] === ['id'] && strtolower((string) $key['on_delete']) === $onDelete) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                throw new RuntimeException("Cannot safely resume the currency conversion migration: {$table}.{$column} has an unexpected foreign key. Inspect it before retrying.");
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back would delete currency conversion history.');
    }
};
