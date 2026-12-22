<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRate;

/**
 * Standard rate periods the open vat-rates dataset leaves out, from the national tax authority. The weekly sync
 * writes the dataset over the history, so the seeder applies them again after it; once the dataset lists a period,
 * its own row is kept and nothing is added.
 */
final class HistoryCorrections
{
    /**
     * @var array<string, list<array{from: string, to: ?string, rate: float, source: string}>>
     */
    public const PERIODS = [
        // Ireland's temporary cut, in Revenue's table of historical rates and in the Commission's TEDB (both read on
        // 21 December 2026): https://www.revenue.ie/en/vat/vat-rates/historical-vat-rates/index.aspx
        'IE' => [
            ['from' => '2020-09-01', 'to' => '2021-03-01', 'rate' => 21.0, 'source' => 'Revenue (revenue.ie)'],
            ['from' => '2021-03-01', 'to' => null, 'rate' => 23.0, 'source' => 'Revenue (revenue.ie)'],
        ],
    ];

    /**
     * The end of a period the dataset leaves open: the start of the first correction after it. The import writes it
     * straight away, so a sync without news changes no row.
     */
    public static function endOf(string $iso, string $type, string $start): ?string
    {
        return $type === 'standard'
            ? collect(self::PERIODS[$iso] ?? [])->pluck('from')->sort()->first(fn (string $from) => $from > $start)
            : null;
    }

    public static function apply(): void
    {
        foreach (self::PERIODS as $iso => $periods) {
            $country = Country::query()->where('iso_code', $iso)->first();

            foreach ($country ? $periods : [] as $period) {
                $history = fn () => VatRate::query()->where('country_id', $country->id)->where('type', 'standard');

                // The period before now ends where this one starts.
                $history()
                    ->whereDate('effective_from', '<', $period['from'])
                    ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>', $period['from']))
                    ->update(['effective_to' => $period['from']]);

                if ($history()->whereDate('effective_from', $period['from'])->doesntExist()) {
                    VatRate::create([
                        'country_id' => $country->id,
                        'type' => 'standard',
                        'rate' => $period['rate'],
                        'effective_from' => $period['from'],
                        'effective_to' => $period['to'],
                        'source' => $period['source'],
                    ]);
                }
            }
        }
    }
}
