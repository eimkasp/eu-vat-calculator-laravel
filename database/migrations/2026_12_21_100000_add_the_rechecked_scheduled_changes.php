<?php

use App\Models\VatRateChange;
use App\Support\Vat\ScheduledChanges;
use Illuminate\Database\Migrations\Migration;

/**
 * Greek hygiene products, Danish books and Dutch balloon flights, found when the 2027 tracker was rechecked.
 */
return new class extends Migration
{
    public function up(): void
    {
        ScheduledChanges::apply();
    }

    public function down(): void
    {
        VatRateChange::query()->whereIn('category', ['hygiene_products', 'books', 'balloon_flights'])->delete();
    }
};
