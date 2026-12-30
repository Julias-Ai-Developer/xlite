<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_system_admin')->default(false);
        });
        Schema::table('households', function (Blueprint $table) {
            $table->timestamp('client_listed_at')->nullable();
            $table->timestamp('client_removed_at')->nullable();
            $table->foreignId('client_removed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_removed_by');
            $table->dropColumn(['client_listed_at', 'client_removed_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_system_admin'));
    }
};
