<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_items', function (Blueprint $table) {
            $table->string('default_type', 20)->default('occasional');
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->string('expense_type', 20)->default('occasional');
        });
        Schema::create('monthly_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_item_id')->constrained()->restrictOnDelete();
            $table->decimal('expected_amount', 15, 0);
            $table->unsignedTinyInteger('due_day')->default(1);
            $table->date('start_month');
            $table->timestamps();
            $table->unique(['household_id', 'expense_item_id'], 'bills_household_item_unique');
        });
        Schema::create('bill_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->decimal('amount', 15, 0);
            $table->timestamps();
            $table->unique(['expense_id', 'month'], 'bill_allocation_expense_month_unique');
            $table->index(['monthly_bill_id', 'month']);
        });
        Schema::create('shopping_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_item_id')->constrained()->restrictOnDelete();
            $table->decimal('expected_amount', 15, 0);
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('bought_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopping_list_items');
        Schema::dropIfExists('bill_payment_allocations');
        Schema::dropIfExists('monthly_bills');
        Schema::table('expenses', fn (Blueprint $table) => $table->dropColumn('expense_type'));
        Schema::table('expense_items', fn (Blueprint $table) => $table->dropColumn('default_type'));
    }
};
