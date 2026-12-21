<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRateChange;

/**
 * Which reduced, super-reduced and parking rates a member state had on which days since the One Stop Shop started.
 *
 * The synced dataset has standard rates only. The periods below come from the European Commission's Taxes in Europe
 * Database (https://ec.europa.eu/taxation_customs/tedb/), asked for the first day of every month from July 2021 to
 * January 2027 on 22 December 2026. Regional and temporary rates are left out. A rate whose first day the answers do
 * not show counts from the start, so a rate is refused only where the Commission's list shows it did not apply.
 */
final class ReducedRateHistory
{
    /** @var array<string, list<array{0: float, 1: ?string, 2: ?string}>> rate, first day, last day */
    private const PERIODS = [
        'AT' => [[4.9, '2026-07-01', null]],
        'CZ' => [[10.0, null, '2023-12-31'], [15.0, null, '2023-12-31'], [12.0, '2024-01-01', null]],
        'EE' => [[5.0, null, '2024-12-31'], [13.0, '2025-01-01', null]],
        'FI' => [[14.0, null, '2025-12-31'], [13.5, '2026-01-01', null]],
        'LT' => [[9.0, null, '2025-12-31'], [12.0, '2026-01-01', null]],
        'LU' => [
            [8.0, null, '2022-12-31'], [14.0, null, '2022-12-31'],
            [7.0, '2023-01-01', '2023-12-31'], [13.0, '2023-01-01', '2023-12-31'],
            [8.0, '2024-01-01', null], [14.0, '2024-01-01', null],
        ],
        'RO' => [[5.0, null, '2025-07-31'], [9.0, null, '2025-07-31'], [11.0, '2025-08-01', null]],
        'SK' => [[10.0, null, '2024-12-31'], [19.0, '2025-01-01', null]],
    ];

    /**
     * Today's rates, the ones that ended and the ones a confirmed change will start.
     *
     * @return list<array{rate: float, from: ?string, to: ?string}>
     */
    public static function periods(Country $country): array
    {
        $listed = collect(self::PERIODS[$country->iso_code] ?? [])->map(fn (array $period) => ['rate' => $period[0], 'from' => $period[1], 'to' => $period[2]]);
        $changes = $country->vatRateChanges
            ->filter(fn (VatRateChange $change) => $change->rate_type !== 'standard' && $change->category === null && $change->change_date)
            ->sortBy('change_date');
        $periods = $listed->whereNotNull('to')->values()->all();
        $open = [];

        foreach ([...$country->reducedRates(), (float) $country->super_reduced_rate, (float) $country->parking_rate] as $rate) {
            if ($rate > 0) {
                $start = $listed->whereNull('to')->first(fn (array $period) => self::same($period['rate'], $rate))['from']
                    ?? $changes->last(fn (VatRateChange $change) => self::same((float) $change->new_rate, $rate) && ! $change->change_date->isFuture())?->change_date->toDateString();
                $open[(string) $rate] = ['rate' => $rate, 'from' => $start, 'to' => null];
            }
        }

        foreach ($changes as $change) {
            [$old, $new, $day] = [(float) $change->old_rate, (float) $change->new_rate, $change->change_date];
            $ended = $listed->contains(fn (array $period) => self::same($period['rate'], $old));

            if ($old > 0 && ! $ended && ! isset($open[(string) $old]) && ! $day->isFuture()) {
                $periods[] = ['rate' => $old, 'from' => null, 'to' => $day->subDay()->toDateString()];
            }

            if ($new > 0 && $day->isFuture() && ! isset($open[(string) $new])) {
                $periods[] = ['rate' => $new, 'from' => $day->toDateString(), 'to' => null];
            }
        }

        return [...array_values($open), ...$periods];
    }

    private static function same(float $a, float $b): bool
    {
        return abs($a - $b) < 0.001;
    }
}
