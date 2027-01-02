<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_bills', fn (Blueprint $table) => $table->date('end_month')->nullable());
    }

    public function down(): void
    {
        Schema::table('monthly_bills', fn (Blueprint $table) => $table->dropColumn('end_month'));
    }
};
