<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRateChange;

/**
 * Confirmed changes the synced rate history cannot hold: goods or services that move to another rate on a set date
 * while the country's list of rates stays as it is. Every entry is in an adopted law, checked on 21 December 2026
 * against the official text it links to. A bill, or a measure an official source does not confirm, does not belong
 * here.
 *
 * `category` is a key of `ui.change_category`. To add or correct an entry, edit the list and call apply() from a new
 * migration.
 */
final class ScheduledChanges
{
    /**
     * @var list<array{iso: string, category: string, rate_type: string, old_rate: float, new_rate: float, change_date: string, announced_date: string, description: string, source: string, source_url: string}>
     */
    public const CHANGES = [
        [
            'iso' => 'CZ',
            'category' => 'restaurant_drinks',
            'rate_type' => 'reduced',
            'old_rate' => 21,
            'new_rate' => 12,
            'change_date' => '2027-01-01',
            'announced_date' => '2026-10-07',
            'description' => 'Non-alcoholic drinks served as part of a catering service move to the reduced rate (Act 180/2026). Alcoholic drinks stay at 21%.',
            'source' => 'Czech Ministry of Finance',
            'source_url' => 'https://mf.gov.cz/cs/ministerstvo/media/tiskove-zpravy/2026/snemovna-prehlasovala-senat-a-stvrdila-zavedeni-ee-65151',
        ],
        [
            'iso' => 'GR',
            'category' => 'hygiene_products',
            'rate_type' => 'reduced',
            'old_rate' => 24,
            'new_rate' => 13,
            'change_date' => '2027-01-01',
            'announced_date' => '2026-11-13',
            'description' => 'Sanitary towels, tampons and adult incontinence nappies move to the 13% rate (Law 5355/2026, articles 19 and 53).',
            'source' => 'Greek Government Gazette, A 188/2026',
            'source_url' => 'https://ia37rg02wpsa01.blob.core.windows.net/fek/01/2026/20260100188.pdf',
        ],
        [
            'iso' => 'HR',
            'category' => 'heating_energy',
            'rate_type' => 'reduced',
            'old_rate' => 5,
            'new_rate' => 13,
            'change_date' => '2027-04-01',
            'announced_date' => '2026-03-27',
            'description' => 'The temporary 5% rate on natural gas, district heating, firewood, pellets, briquettes and wood chips ends on 31 March 2027. The 13% rate applies again unless the measure is extended.',
            'source' => 'Croatian Official Gazette, NN 32/2026',
            'source_url' => 'https://narodne-novine.nn.hr/clanci/sluzbeni/2026_03_32_377.html',
        ],
        [
            'iso' => 'LV',
            'category' => 'staple_foods',
            'rate_type' => 'reduced',
            'old_rate' => 12,
            'new_rate' => 21,
            'change_date' => '2027-07-01',
            'announced_date' => '2025-12-03',
            'description' => 'The one-year 12% rate on bread, milk, fresh poultry and eggs ends on 30 June 2027. The 21% rate applies again unless the measure is extended.',
            'source' => 'Latvian VAT Act, Likumi.lv',
            'source_url' => 'https://likumi.lv/ta/id/253451-pievienotas-vertibas-nodokla-likums',
        ],
        [
            'iso' => 'DK',
            'category' => 'books',
            'rate_type' => 'zero',
            'old_rate' => 25,
            'new_rate' => 0,
            'change_date' => '2027-07-01',
            'announced_date' => '2026-11-17',
            'description' => 'Books, including books delivered electronically, move to the zero rate (Act 1001 of 17 November 2026).',
            'source' => 'Danish Official Gazette, Act 1001/2026',
            'source_url' => 'https://www.retsinformation.dk/eli/lta/2026/1001',
        ],
        [
            'iso' => 'SE',
            'category' => 'food',
            'rate_type' => 'reduced',
            'old_rate' => 6,
            'new_rate' => 12,
            'change_date' => '2028-01-01',
            'announced_date' => '2026-02-25',
            'description' => 'The temporary 6% rate on food ends on 31 December 2027. The 12% rate applies again unless the measure is extended. Restaurant meals stay at 12% throughout.',
            'source' => 'Swedish Riksdag',
            'source_url' => 'https://www.riksdagen.se/en/news/articles/2026/feb/25/temporarily-reduced-vat-on-food_cmsd274f5ec-c794-4c1f-8eaf-7811a27dfcb5en/',
        ],
        [
            'iso' => 'NL',
            'category' => 'balloon_flights',
            'rate_type' => 'reduced',
            'old_rate' => 9,
            'new_rate' => 21,
            'change_date' => '2028-01-01',
            'announced_date' => '2026-12-21',
            'description' => 'Balloon flights leave the reduced rate (Tax Plan 2027). The 21% rate also applies to flights paid for earlier but flown from 1 January 2028.',
            'source' => 'Dutch Bulletin of Acts and Decrees, Stb. 2026, 484',
            'source_url' => 'https://zoek.officielebekendmakingen.nl/stb-2026-484.html',
        ],
    ];

    /**
     * Adds the missing entries and updates the ones that differ. Applying the list twice changes nothing.
     *
     * @return int The number of rows written.
     */
    public static function apply(): int
    {
        $written = 0;

        foreach (self::CHANGES as $entry) {
            $countryId = Country::query()->where('iso_code', $entry['iso'])->value('id');

            if (! $countryId) {
                continue;
            }

            $change = VatRateChange::query()
                ->where('country_id', $countryId)
                ->where('category', $entry['category'])
                ->whereDate('change_date', $entry['change_date'])
                ->firstOrNew();

            $change->fill(['country_id' => $countryId] + array_diff_key($entry, ['iso' => null]));
            $change->percentage_change = $change->calculatePercentageChange();
            $change->change_direction = $change->determineChangeDirection();

            if ($change->isDirty()) {
                $change->save();
                $written++;
            }
        }

        return $written;
    }

    public static function remove(): void
    {
        VatRateChange::query()->whereIn('category', array_column(self::CHANGES, 'category'))->delete();
    }
}
