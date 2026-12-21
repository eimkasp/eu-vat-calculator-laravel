<?php

use App\Support\Vat\ScheduledChanges;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vat_rate_changes', function (Blueprint $table) {
            // Set when only some goods or services change rate; null when the whole rate changes.
            $table->string('category', 40)->nullable()->after('rate_type');
        });

        ScheduledChanges::apply();
    }

    public function down(): void
    {
        ScheduledChanges::remove();

        Schema::table('vat_rate_changes', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
