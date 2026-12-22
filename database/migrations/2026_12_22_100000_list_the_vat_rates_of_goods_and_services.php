<?php

use App\Models\VatRateRule;
use App\Services\Tedb\GoodsRateImporter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the Commission's heading and note to each rule, and loads the list that ships with the site into a table that
 * is still empty, so the pages work before the first weekly import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vat_rate_rules', function (Blueprint $table) {
            $table->text('heading')->nullable()->after('rate');
            $table->text('note')->nullable()->after('heading');
        });

        if (VatRateRule::query()->doesntExist()) {
            $snapshot = GoodsRateImporter::snapshot();
            app(GoodsRateImporter::class)->store(collect($snapshot['countries']), CarbonImmutable::parse($snapshot['listed_on']));
        }
    }

    public function down(): void
    {
        Schema::table('vat_rate_rules', function (Blueprint $table) {
            $table->dropColumn(['heading', 'note']);
        });
    }
};
