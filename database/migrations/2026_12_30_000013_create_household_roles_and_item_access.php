<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->json('modules');
            $table->json('permissions');
            $table->timestamps();
            $table->unique(['household_id', 'name']);
        });
        Schema::table('household_user', function (Blueprint $table) {
            $table->foreignId('household_role_id')->nullable()->constrained('household_roles')->restrictOnDelete();
            $table->json('allowed_item_ids')->nullable();
        });
        Schema::table('household_invitations', function (Blueprint $table) {
            $table->foreignId('household_role_id')->nullable()->constrained('household_roles')->restrictOnDelete();
            $table->json('allowed_item_ids')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back would discard household roles and item restrictions.');
    }
};
