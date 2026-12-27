<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The table grows by a row per country view and per calculation, and the admin dashboard read all of it every
     * five seconds. The id follows created_at because the admin lists sort by both; the last column lets the
     * average rate and the chart be answered from the index alone.
     */
    public function up(): void
    {
        Schema::table('country_analytics', function (Blueprint $table) {
            $table->index(['type', 'created_at', 'id', 'rate_used']);
            $table->index(['created_at', 'id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('country_analytics', function (Blueprint $table) {
            $table->dropIndex(['type', 'created_at', 'id', 'rate_used']);
            $table->dropIndex(['created_at', 'id', 'type']);
        });
    }
};
