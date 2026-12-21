<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Services\Tedb\TedbRate;
use Illuminate\Support\Collection;

/**
 * Compares the rates the site shows for a member state with the Commission's Taxes in Europe Database.
 *
 * The figures are compared, not their labels: the database files Luxembourg's 14% as both a parking and a reduced
 * rate, and the Commission's own published table labels some rates differently (see RateCorrections). Rates for one
 * region are left out, and a rate that only a temporary measure uses is not reported as missing.
 */
final class CommissionComparison
{
    /**
     * @param  Collection<int, TedbRate>  $listed  The database's lines for this country
     * @return list<RateDifference>|null Null when the answer has no standard rate, so there is nothing to compare with
     */
    public static function compare(Country $country, Collection $listed): ?array
    {
        // A second standard rate is a regional one (7% in the Canary Islands), and those are always lower.
        $standard = $listed->where('type', 'standard')->max('rate');

        if ($standard === null) {
            return null;
        }

        $differences = [];

        if (! self::same((float) $country->standard_rate, (float) $standard)) {
            $differences[] = new RateDifference('standard', (float) $country->standard_rate, (float) $standard);
        }

        $lower = $listed->filter(fn (TedbRate $rate) => in_array($rate->type, ['reduced', 'super_reduced', 'parking'], true)
            && $rate->rate > 0
            && ! $rate->isRegional());
        $shown = self::shownRates($country);

        $missing = $lower
            ->reject(fn (TedbRate $rate) => $rate->isTemporary())
            ->reject(fn (TedbRate $rate) => self::contains(array_column($shown, 'rate'), (float) $rate->rate))
            ->unique('rate')
            ->sortBy('rate')
            ->values();

        $extra = collect($shown)
            ->reject(fn (array $rate) => self::contains($lower->pluck('rate')->all(), $rate['rate']))
            ->unique('rate')
            ->values();

        // One rate gone and one new of the same kind is a change of that rate, not two findings.
        foreach (['reduced', 'super_reduced', 'parking'] as $type) {
            $new = $missing->where('type', $type)->values();
            $old = $extra->where('type', $type)->values();

            if ($new->count() === 1 && $old->count() === 1) {
                $differences[] = new RateDifference($type, $old[0]['rate'], (float) $new[0]->rate);

                continue;
            }

            foreach ($old as $rate) {
                $differences[] = new RateDifference($type, $rate['rate'], null);
            }

            foreach ($new as $rate) {
                $differences[] = new RateDifference($type, null, (float) $rate->rate);
            }
        }

        return $differences;
    }

    /**
     * @return list<array{type: string, rate: float}>
     */
    private static function shownRates(Country $country): array
    {
        $rates = array_map(fn (float $rate) => ['type' => 'reduced', 'rate' => $rate], $country->reducedRates());

        foreach (['super_reduced', 'parking'] as $type) {
            if (($rate = $country->rateForType($type)) !== null) {
                $rates[] = ['type' => $type, 'rate' => $rate];
            }
        }

        return $rates;
    }

    /**
     * @param  list<float|null>  $rates
     */
    private static function contains(array $rates, float $rate): bool
    {
        foreach ($rates as $candidate) {
            if ($candidate !== null && self::same((float) $candidate, $rate)) {
                return true;
            }
        }

        return false;
    }

    private static function same(float $a, float $b): bool
    {
        return abs($a - $b) < 0.005;
    }
}
