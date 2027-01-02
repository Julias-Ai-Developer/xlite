<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_amount_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('monthly_bill_id')->constrained()->cascadeOnDelete();
            $table->date('effective_month');
            $table->decimal('amount', 15, 0);
            $table->timestamps();
            $table->unique(['monthly_bill_id', 'effective_month'], 'bill_period_month_unique');
        });
        DB::table('monthly_bills')->orderBy('id')->chunkById(200, function ($bills) {
            foreach ($bills as $bill) {
                DB::table('bill_amount_periods')->insert(['monthly_bill_id' => $bill->id, 'effective_month' => $bill->start_month, 'amount' => $bill->expected_amount, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_amount_periods');
    }
};
