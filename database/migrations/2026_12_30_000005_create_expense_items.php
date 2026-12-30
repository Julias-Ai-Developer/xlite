<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('name_key');
            $table->timestamps();
            $table->unique(['household_id', 'name_key']);
        });
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('expense_item_id')->nullable()->constrained('expense_items')->restrictOnDelete();
        });

        DB::table('expenses')->leftJoin('categories', 'categories.id', '=', 'expenses.category_id')
            ->select('expenses.id', 'expenses.household_id', 'expenses.description', 'categories.name as category_name')
            ->orderBy('expenses.id')->chunkById(200, function ($expenses) {
                foreach ($expenses as $expense) {
                    $name = trim((string) $expense->description);
                    if ($name === '') {
                        $name = trim((string) $expense->category_name);
                    }
                    if ($name === '') {
                        $name = 'Unnamed expense';
                    }
                    $key = mb_strtolower($name);
                    $item = DB::table('expense_items')->where('household_id', $expense->household_id)->where('name_key', $key)->first();
                    $id = $item?->id ?? DB::table('expense_items')->insertGetId(['household_id' => $expense->household_id, 'name' => $name, 'name_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('expenses')->where('id', $expense->id)->update(['expense_item_id' => $id]);
                }
            }, 'expenses.id', 'id');
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back would remove managed expense items and their links.');
    }
};
