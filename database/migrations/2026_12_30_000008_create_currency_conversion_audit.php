<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
        Schema::create('currency_conversion_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('currency_conversion_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('expense_id');
            $table->decimal('old_amount', 15, 0);
            $table->decimal('new_amount', 15, 0);
            $table->boolean('was_trashed');
            $table->unique(['currency_conversion_id', 'expense_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back would delete currency conversion history.');
    }
};
