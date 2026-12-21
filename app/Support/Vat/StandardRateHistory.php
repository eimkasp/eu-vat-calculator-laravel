<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRate;
use App\Models\VatRateChange;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The standard VAT rate a country applied, applies or will apply on a given day: the recorded history, then the rate
 * in force, then the confirmed changes ahead. Reduced rates have no recorded history.
 *
 * "from" is null when the start of the rate in force today is not recorded.
 *
 * @phpstan-type Period array{rate: float, from: ?CarbonImmutable, to: ?CarbonImmutable}
 */
final class StandardRateHistory
{
    /** How far ahead a date may lie; a rate further away is anyone's guess. */
    public const MONTHS_AHEAD = 12;

    /**
     * The period that covers the day, with its first and last day; null when nothing is recorded for it.
     *
     * @return ?Period
     */
    public static function on(Country $country, CarbonInterface $date): ?array
    {
        $date = CarbonImmutable::parse($date->toDateString());
        $today = CarbonImmutable::today();

        if ($date->isAfter(self::lastDate())) {
            return null;
        }

        foreach (array_reverse(self::periods($country)) as $period) {
            // Without a recorded start, yesterday still counts: it is "today" for a visitor west of the server.
            if (($period['from'] ?? $today->subDay())->lte($date) && ($period['to'] === null || $period['to']->gte($date))) {
                return $period;
            }
        }

        return null;
    }

    /**
     * A day written as 2020-10-01; null for anything else.
     */
    public static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    public static function lastDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->addMonthsNoOverflow(self::MONTHS_AHEAD);
    }

    /**
     * The periods as the API and the MCP server give them, newest first.
     *
     * @return list<array{rate: float, from: ?string, to: ?string}>
     */
    public static function toArray(Country $country): array
    {
        return array_map(fn (array $period) => [
            'rate' => $period['rate'],
            'from' => $period['from']?->toDateString(),
            'to' => $period['to']?->toDateString(),
        ], array_reverse(self::periods($country)));
    }

    /**
     * Every period in order. Two in a row with the same rate are one.
     *
     * @return list<Period>
     */
    public static function periods(Country $country): array
    {
        $today = CarbonImmutable::today();
        $periods = [];

        $changes = $country->vatRateChanges
            ->filter(fn (VatRateChange $change) => $change->rate_type === 'standard' && $change->category === null && $change->new_rate !== null && $change->change_date)
            ->sortBy('change_date');

        $recorded = $country->vatRates
            ->filter(fn (VatRate $rate) => $rate->type === 'standard' && $rate->effective_from && $rate->effective_from->lte($today))
            ->sortBy('effective_from');

        foreach ($recorded as $rate) {
            self::append($periods, (float) $rate->rate, CarbonImmutable::parse($rate->effective_from), $rate->effective_to ? CarbonImmutable::parse($rate->effective_to) : null);
        }

        // Confirmed changes the dataset does not list yet. They stay in the history once their day has come.
        $newest = $recorded->last()?->effective_from;
        $confirmed = $changes->filter(fn (VatRateChange $change) => $newest === null || $change->change_date->gt($newest));
        [$past, $ahead] = $confirmed->partition(fn (VatRateChange $change) => $change->change_date->lte($today));

        foreach ($past as $change) {
            self::append($periods, (float) $change->new_rate, CarbonImmutable::parse($change->change_date), null);
        }

        // An administrator may have changed the country's rate before the history did, and then that rate is today's.
        // On the day of a recorded change it is the other way round: the country follows its history overnight.
        $last = array_key_last($periods);
        $current = (float) $country->standard_rate;
        $corrected = $last !== null && $past->isEmpty() && $periods[$last]['from']->lt($today->subDay()) && abs($periods[$last]['rate'] - $current) > 0.001;

        if ($last === null || $periods[$last]['to']?->lt($today) || $corrected) {
            self::append($periods, $current, $today, null);
            $periods[array_key_last($periods)]['from'] = null;
        }

        foreach ($ahead as $change) {
            self::append($periods, (float) $change->new_rate, CarbonImmutable::parse($change->change_date), null);
        }

        return $periods;
    }

    /**
     * @param  list<Period>  $periods
     */
    private static function append(array &$periods, float $rate, CarbonImmutable $from, ?CarbonImmutable $to): void
    {
        $last = array_key_last($periods);

        // The dataset gives an end date as the day after the last day, or in a few places as the last day itself.
        // Either way the next period starts within a day of it, and otherwise there is a gap.
        if ($last !== null && ($periods[$last]['to'] === null || $periods[$last]['to']->addDay()->gte($from))) {
            if (abs($periods[$last]['rate'] - $rate) < 0.001) {
                $periods[$last]['to'] = $to;

                return;
            }

            $periods[$last]['to'] = $from->subDay();
        }

        $periods[] = ['rate' => $rate, 'from' => $from, 'to' => $to];
    }
}
