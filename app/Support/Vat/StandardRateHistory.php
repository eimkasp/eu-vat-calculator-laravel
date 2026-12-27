<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRate;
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
        $day = $date->toDateString();
        // Without a recorded start, yesterday still counts: it is "today" for a visitor west of the server.
        $yesterday = self::shift(CarbonImmutable::today()->toDateString(), '-1 day');

        if ($day > self::lastDate()->toDateString()) {
            return null;
        }

        foreach (self::toArray($country) as $period) {
            if (($period['from'] ?? $yesterday) <= $day && ($period['to'] ?? $day) >= $day) {
                return self::withDates($period);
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
     * @param  ?iterable<object>  $rates  the country's rows of vat_rates, when they are already read
     * @return list<array{rate: float, from: ?string, to: ?string}>
     */
    public static function toArray(Country $country, ?iterable $rates = null): array
    {
        return array_reverse(self::days($country, $rates));
    }

    /**
     * Every period in order. Two in a row with the same rate are one.
     *
     * @return list<Period>
     */
    public static function periods(Country $country): array
    {
        return array_map(self::withDates(...), self::days($country));
    }

    /**
     * The periods with each day as text (2020-10-01), which sorts and compares the way dates do. A model builds a new
     * date object every time one of its dates is read, which is too slow for a page that needs every member state.
     *
     * @param  ?iterable<object>  $rates
     * @return list<array{rate: float, from: ?string, to: ?string}>
     */
    private static function days(Country $country, ?iterable $rates = null): array
    {
        $today = CarbonImmutable::today()->toDateString();
        $periods = $recorded = $changes = [];

        foreach ($country->vatRateChanges as $change) {
            $row = $change->getAttributes();

            if ($row['rate_type'] === 'standard' && ($row['category'] ?? null) === null && $row['new_rate'] !== null && $row['change_date']) {
                $changes[] = ['rate' => (float) $row['new_rate'], 'from' => self::day($row['change_date'])];
            }
        }

        foreach ($rates ?? $country->vatRates as $rate) {
            $row = $rate instanceof VatRate ? $rate->getAttributes() : (array) $rate;

            if ($row['type'] === 'standard' && $row['effective_from'] && self::day($row['effective_from']) <= $today) {
                $recorded[] = ['rate' => (float) $row['rate'], 'from' => self::day($row['effective_from']), 'to' => self::day($row['effective_to'] ?? null)];
            }
        }

        usort($changes, fn (array $a, array $b) => $a['from'] <=> $b['from']);
        usort($recorded, fn (array $a, array $b) => $a['from'] <=> $b['from']);

        foreach ($recorded as $rate) {
            self::append($periods, $rate['rate'], $rate['from'], $rate['to']);
        }

        // Confirmed changes the dataset does not list yet. They stay in the history once their day has come.
        $newest = $recorded === [] ? '' : end($recorded)['from'];
        $past = array_filter($changes, fn (array $change) => $change['from'] > $newest && $change['from'] <= $today);
        $ahead = array_filter($changes, fn (array $change) => $change['from'] > $today);

        foreach ($past as $change) {
            self::append($periods, $change['rate'], $change['from'], null);
        }

        // An administrator may have changed the country's rate before the history did, and then that rate is today's.
        // On the day of a recorded change it is the other way round: the country follows its history overnight.
        $last = array_key_last($periods);
        $current = (float) $country->standard_rate;
        $corrected = $last !== null && $past === [] && $periods[$last]['from'] < self::shift($today, '-1 day') && abs($periods[$last]['rate'] - $current) > 0.001;

        if ($last === null || ($periods[$last]['to'] ?? $today) < $today || $corrected) {
            self::append($periods, $current, $today, null);
            $periods[array_key_last($periods)]['from'] = null;
        }

        foreach ($ahead as $change) {
            self::append($periods, $change['rate'], $change['from'], null);
        }

        return $periods;
    }

    /**
     * @param  list<array{rate: float, from: ?string, to: ?string}>  $periods
     */
    private static function append(array &$periods, float $rate, string $from, ?string $to): void
    {
        $last = array_key_last($periods);

        // The dataset gives an end date as the day after the last day, or in a few places as the last day itself.
        // Either way the next period starts within a day of it, and otherwise there is a gap.
        if ($last !== null && ($periods[$last]['to'] === null || $periods[$last]['to'] >= $from || self::shift($periods[$last]['to'], '+1 day') === $from)) {
            if (abs($periods[$last]['rate'] - $rate) < 0.001) {
                $periods[$last]['to'] = $to;

                return;
            }

            $periods[$last]['to'] = self::shift($from, '-1 day');
        }

        $periods[] = ['rate' => $rate, 'from' => $from, 'to' => $to];
    }

    /** The day in a date column. MySQL gives 2020-10-01 and SQLite adds a time. */
    private static function day(?string $value): ?string
    {
        return $value ? substr($value, 0, 10) : null;
    }

    private static function shift(string $day, string $by): string
    {
        return date('Y-m-d', strtotime($day.' '.$by));
    }

    /**
     * @param  array{rate: float, from: ?string, to: ?string}  $period
     * @return Period
     */
    private static function withDates(array $period): array
    {
        return [
            'rate' => $period['rate'],
            'from' => $period['from'] === null ? null : CarbonImmutable::parse($period['from']),
            'to' => $period['to'] === null ? null : CarbonImmutable::parse($period['to']),
        ];
    }
}
