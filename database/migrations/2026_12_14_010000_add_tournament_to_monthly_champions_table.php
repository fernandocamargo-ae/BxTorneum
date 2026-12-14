<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            // The tournament this title was won in, to show the deck the champion played.
            $table->foreignId('tournament_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tournament_id');
        });
    }
};
