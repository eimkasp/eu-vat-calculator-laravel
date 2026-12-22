<?php

use Database\Seeders\VatRateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Loads the shipped rate history once, together with the periods it leaves out (Ireland's 21% from 1 September 2020 to
 * 28 February 2021). The history of Cyprus, France, Greece and the United Kingdom never reached the live database.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new VatRateSeeder)->run();
    }

    public function down(): void
    {
        // The periods are part of the record; there is nothing to take back.
    }
};
