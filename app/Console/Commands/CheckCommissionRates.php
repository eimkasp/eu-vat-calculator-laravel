<?php

namespace App\Console\Commands;

use App\Models\Country;
use App\Models\RateReport;
use App\Services\Tedb\TedbClient;
use App\Services\Tedb\TedbUnavailable;
use App\Support\Vat\CommissionComparison;
use App\Support\Vat\RateDifference;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Compares every member state's rates with the Commission's database, for today and for a date ahead. It never
 * changes a rate: a difference becomes a rate report in the admin panel, and a country whose rates match today gets
 * today as its last check, which the site shows next to the rate.
 */
class CheckCommissionRates extends Command
{
    /** More countries than this differing at once means the answer or the comparison is wrong, not the rates. */
    private const PLAUSIBLE_COUNTRIES = 9;

    protected $signature = 'vat:check-commission
        {--ahead=60 : Also compare with the rates listed for this many days from now (0 to skip)}
        {--dry-run : Print the differences without filing reports or updating the last check}';

    protected $description = 'Compare every member state\'s rates with the European Commission\'s Taxes in Europe Database';

    public function handle(TedbClient $tedb): int
    {
        $countries = Country::query()->where('is_eu_member', true)->orderBy('name')->get()->keyBy('iso_code');
        $today = CarbonImmutable::today();
        $ahead = max(0, (int) $this->option('ahead'));

        if ($countries->isEmpty()) {
            $this->error('There are no member states to check.');

            return self::FAILURE;
        }

        try {
            $current = $this->differences($tedb, $countries, $today);
            $coming = $ahead > 0 ? $this->differences($tedb, $countries, $today->addDays($ahead)) : collect();
        } catch (TedbUnavailable $exception) {
            report($exception);
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $differing = $this->differing($current);

        if ($current->isEmpty() || $differing > self::PLAUSIBLE_COUNTRIES) {
            $this->error($current->isEmpty()
                ? 'The answer covers none of the member states. Nothing was changed.'
                : "{$differing} countries differ at once, so the answer is not trusted. Nothing was changed.");

            return self::FAILURE;
        }

        if ($this->differing($coming) > self::PLAUSIBLE_COUNTRIES) {
            $this->warn("Too many countries differ in the list for {$today->addDays($ahead)->toDateString()}, so it is left out.");
            $coming = collect();
        }

        foreach ($current as $iso => $differences) {
            $found = collect($differences)->map(fn (RateDifference $difference) => [$difference, $today])
                ->merge(collect($coming->get($iso, []))->map(fn (RateDifference $difference) => [$difference, $today->addDays($ahead)]))
                ->unique(fn (array $entry) => $entry[0]->key())
                ->values();

            foreach ($found as [$difference, $date]) {
                $this->line("{$countries[$iso]->name}: ".$difference->describe().($date->isSameDay($today) ? '.' : " (list for {$date->toDateString()})."));
            }

            if (! $this->option('dry-run')) {
                DB::transaction(fn () => $this->record($countries[$iso], $found, $today, $coming->has($iso)));
            }
        }

        $this->info($differing === 0
            ? "All {$current->count()} member states checked match the Commission's database."
            : "{$differing} of {$current->count()} member states checked differ from the Commission's database.");

        // A failed run is reported by the scheduler, so a list that shrinks does not go unnoticed.
        if (($left = $countries->diffKeys($current))->isNotEmpty()) {
            $this->error('Not in the answer, so not checked: '.$left->pluck('name')->join(', ').'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  Collection<string, list<RateDifference>>  $countries
     */
    private function differing(Collection $countries): int
    {
        return $countries->filter(fn (array $differences) => $differences !== [])->count();
    }

    /**
     * @param  Collection<string, Country>  $countries
     * @return Collection<string, list<RateDifference>> By ISO code, without the countries the answer leaves out
     */
    private function differences(TedbClient $tedb, Collection $countries, CarbonImmutable $on): Collection
    {
        $listed = $tedb->rates($countries->keys()->all(), $on)->groupBy('country');

        return $countries
            ->map(fn (Country $country, string $iso) => CommissionComparison::compare($country, $listed->get($iso, collect())))
            ->filter(fn (?array $differences) => $differences !== null);
    }

    /**
     * @param  Collection<int, array{RateDifference, CarbonImmutable}>  $found
     * @param  bool  $aheadChecked  Whether the list for the date ahead covers this country
     */
    private function record(Country $country, Collection $found, CarbonImmutable $today, bool $aheadChecked): void
    {
        $reports = RateReport::query()
            ->where('country_id', $country->id)
            ->where('origin', RateReport::ORIGIN_COMMISSION)
            ->get()
            ->groupBy(fn (RateReport $report) => $this->key($report));

        foreach ($found as [$difference, $date]) {
            $known = $reports->pull($difference->key(), collect());

            // Dismissing a rate that was still ahead says nothing about the day it takes effect.
            $dismissed = $known->contains(fn (RateReport $report) => $report->status === RateReport::STATUS_DISMISSED
                && ($date->isAfter($today) || $report->listed_on->lte($report->updated_at)));

            if ($dismissed) {
                continue;
            }

            $report = $known->firstWhere('status', RateReport::STATUS_NEW) ?? new RateReport([
                'country_id' => $country->id,
                'origin' => RateReport::ORIGIN_COMMISSION,
                'status' => RateReport::STATUS_NEW,
                'locale' => 'en',
            ]);

            $report->fill([
                'rate_type' => $difference->type,
                'shown_rate' => $difference->shown,
                'reported_rate' => $difference->listed,
                'source_url' => config('services.tedb.page'),
                'listed_on' => $date,
            ])->save();
        }

        // What the check reported before and no longer finds has been settled, here or in the Commission's database. A
        // rate that was ahead stays open when this run has no list for the date ahead.
        $reports->flatten()
            ->where('status', RateReport::STATUS_NEW)
            ->reject(fn (RateReport $report) => ! $aheadChecked && $report->listed_on->isAfter($today))
            ->each->update(['status' => RateReport::STATUS_CORRECTED]);

        if ($found->doesntContain(fn (array $entry) => $entry[1]->isSameDay($today))) {
            // Written past the model: a check is not a change of the rate, so it leaves `updated_at` and the audit log alone.
            DB::table('countries')->where('id', $country->id)->update(['last_verified_at' => now()]);
        }
    }

    private function key(RateReport $report): string
    {
        return (new RateDifference(
            $report->rate_type,
            $report->shown_rate === null ? null : (float) $report->shown_rate,
            $report->reported_rate === null ? null : (float) $report->reported_rate,
        ))->key();
    }
}
