<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('households')->orderBy('id')->chunkById(200, function ($households) {
            foreach ($households as $household) {
                $firstMember = DB::table('household_user')->where('household_id', $household->id)->orderBy('id')->first();
                if ($firstMember && $household->created_at && $firstMember->created_at && abs(Carbon::parse($household->created_at)->diffInSeconds(Carbon::parse($firstMember->created_at))) <= 5) {
                    DB::table('households')->where('id', $household->id)->update(['created_by' => $firstMember->user_id]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
        });
    }
};
