<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Services\Tedb\GoodsRateImporter;
use App\Services\Tedb\TedbClient;
use App\Services\Tedb\TedbUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Reads which goods and services have which VAT rate from the Commission's Taxes in Europe Database and publishes them
 * on the pages under /vat-rates. It never touches the countries' own rates; `vat:check-commission` compares those.
 */
class ImportGoodsRates extends Command
{
    /** An answer that covers fewer member states than this is not used. */
    private const FEWEST_COUNTRIES = 20;

    protected $signature = 'vat:import-goods-rates
        {--snapshot : Load the list that ships with the site instead of asking the Commission}
        {--write-snapshot : Also save the answer as the list that ships with the site}';

    protected $description = 'Import the VAT rate of each category of goods and services from the European Commission';

    public function handle(TedbClient $tedb, GoodsRateImporter $importer): int
    {
        if ($this->option('snapshot')) {
            $snapshot = GoodsRateImporter::snapshot();
            [$rows, $listedOn] = [collect($snapshot['countries']), CarbonImmutable::parse($snapshot['listed_on'])];
        } else {
            $listedOn = CarbonImmutable::now();

            try {
                $rows = $importer->rows($tedb->rates(Country::EU_MEMBER_CODES, $listedOn), $listedOn);
            } catch (TedbUnavailable $exception) {
                report($exception);
                $this->error($exception->getMessage());

                return self::FAILURE;
            }
        }

        if ($rows->count() < self::FEWEST_COUNTRIES) {
            $this->error("The answer covers {$rows->count()} member states only. Nothing was changed.");

            return self::FAILURE;
        }

        if ($this->option('write-snapshot')) {
            $importer->writeSnapshot($rows, $listedOn);
        }

        $result = $importer->store($rows, $listedOn);

        $this->info($result['changed'] === [] ? 'No rate changed.' : 'Updated: '.implode(', ', $result['changed']).'.');

        if ($result['held'] !== []) {
            $this->warn('A category is missing, so its rates stay until the next answer: '.implode(', ', $result['held']).'.');
        }

        if ($result['skipped'] !== []) {
            $this->error('Too few rates in the answer, so left as they were: '.implode(', ', $result['skipped']).'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
