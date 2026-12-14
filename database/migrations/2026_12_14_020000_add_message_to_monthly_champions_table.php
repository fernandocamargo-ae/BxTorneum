<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            // A word for the champion and the community, shown under the featured month.
            $table->text('message')->nullable()->after('tournament_id');
        });
    }

    public function down(): void
    {
        Schema::table('monthly_champions', function (Blueprint $table) {
            $table->dropColumn('message');
        });
    }
};
