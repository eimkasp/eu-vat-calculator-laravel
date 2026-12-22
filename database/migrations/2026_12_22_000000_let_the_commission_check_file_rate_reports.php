<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rate_reports', function (Blueprint $table) {
            $table->string('origin', 20)->default('visitor')->after('country_id');
            // The date the Commission's list was asked for: today, or a date ahead for a rate that is coming.
            $table->date('listed_on')->nullable()->after('source_url');
            // Empty when the Commission no longer lists the rate the site shows.
            $table->decimal('reported_rate', 5, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('rate_reports')->whereNull('reported_rate')->delete();

        Schema::table('rate_reports', function (Blueprint $table) {
            $table->dropColumn(['origin', 'listed_on']);
            $table->decimal('reported_rate', 5, 2)->nullable(false)->change();
        });
    }
};
