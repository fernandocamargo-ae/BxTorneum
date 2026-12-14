<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            // Which title of the month this is (a month can have several, e.g. the monthly and the champions' tournament).
            $table->string('title')->nullable()->after('month');
            // The champion's account, for their photo and profile; the typed name stays as a fallback.
            $table->foreignId('user_id')->nullable()->after('champion_nickname')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('title');
        });
    }
};
