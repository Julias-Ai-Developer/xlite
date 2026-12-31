<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_user', function (Blueprint $table) {
            $table->json('permissions')->nullable();
        });
        $defaults = ['expense_create', 'expense_edit', 'expense_trash', 'expense_restore', 'item_create', 'item_edit', 'item_delete'];
        DB::table('household_user')->where('role', 'member')->whereNull('permissions')->update(['permissions' => json_encode($defaults)]);
    }

    public function down(): void
    {
        Schema::table('household_user', fn (Blueprint $table) => $table->dropColumn('permissions'));
    }
};
