<?php

namespace App\Support\Vat;

use Illuminate\Support\Str;

/**
 * The goods and services the site lists VAT rates for, and the headings of the Commission's Taxes in Europe Database
 * (TEDB) each one gathers. Names are translated under `ui.goods.names`.
 */
final class GoodsCategories
{
    /** Everything under a heading without a category of its own; shown on the country pages only. */
    public const OTHER = 'other';

    /** TEDB leaves out some countries' energy rates (Ireland, Malta), so there is no page comparing them. */
    public const ENERGY = 'energy';

    /**
     * In reading order. The first heading is the category itself; a rate under another one keeps that heading's text.
     *
     * @var array<string, list<string>>
     */
    public const HEADINGS = [
        'food' => ['FOODSTUFFS'],
        'restaurants' => ['RESTAURANT', 'FOOD_SERVICE'],
        'hotels' => ['ACCOMMODATION', 'HOLIDAY_ACCOMMODATION'],
        'books' => ['LOAN_LIBRARIES', 'BOOKS', 'NEWSPAPERS', 'PERIODICALS'],
        'medicines' => ['PHARMACEUTICAL_PRODUCTS'],
        'medical-equipment' => ['MEDICAL_EQUIPMENT'],
        'medical-care' => ['MEDICAL_CARE'],
        'passenger-transport' => ['TRANSPORT_PASSENGERS'],
        'cultural-events' => ['CULTURAL_EVENTS', 'THEATRE_PERFORMANCES', 'EVENT_ACCESS'],
        'sports' => ['SPORTING_EVENTS', 'ADMISSION_SPORTING_EVENTS', 'SPORTING_FACILITY_ACCESS'],
        'broadcasting' => ['BROADCASTING_SERVICES', 'CERTAIN_BROADCASTING_SERVICES'],
        'writers-and-artists' => ['WRITERS_SERVICES', 'ROYALTIES'],
        'works-of-art' => ['PICTURES', 'IMPRESSIONS', 'SCULPTURES', 'SCULPTURE_CASTS', 'TAPESTRIES', 'CERAMICS', 'ENAMELS', 'PHOTOGRAPHS', 'POSTAGE', 'ZOOLOGICAL', '100_YEARS_OLD', 'ANTIQUES'],
        'water' => ['SUPPLY_WATER'],
        self::ENERGY => ['SUPPLY_ELECTRICITY', 'SUPPLY_GAS', 'SUPPLY_HEATING', 'SUSTAINABLE_ENERGY', 'FOSSIL_FUEL', 'HEAT_COOLING_STEAM', 'FUEL_MINERAL_OIL'],
        'firewood' => ['WOOD_ARTICLE98', 'WOOD'],
        'solar-panels' => ['SOLAR_PANELS'],
        'social-housing' => ['HOUSING_PROVISION'],
        'home-renovation' => ['PRIVATE_DWELLINGS', 'RENOVATION', 'RESIDENTIAL_RENOVATION', 'NON_OWNED_RESIDENCY_RENOVATION'],
        'repairs' => ['CLOTHING_REPAIR', 'SHOES_REPAIR'],
        'hairdressing' => ['HAIRDRESSING'],
        'home-care' => ['DOMESTIC_CARE'],
        'social-services' => ['SOCIAL_WELLBEING'],
        'funeral-services' => ['UNDERTAKERS_SERVICES', 'FUNERAL'],
        'waste-collection' => ['STREET_CLEANING', 'WASTE_TREATMENT', 'WASTE_TREATMENT_REFUSAL'],
        'farming-supplies' => ['AGRICULTURAL_PRODUCTION', 'CERTAIN_AGRICULTURAL_INPUT', 'AGRICULTURAL_EQUIPMENT', 'CHEMICAL_FERTILISERS', 'CHEMICAL_PESTICIDES_ENVIRONMENT', 'LIVE_EQUINES'],
        'plants-and-flowers' => ['PLANT'],
        'child-car-seats' => ['CHILDREN_CAR_SEATS'],
    ];

    /** Headings that name an article of the VAT Directive instead of goods, so only the note says what they cover. */
    public const LEGAL_HEADINGS = ['EXEMPTION_SUPERREDUCED', 'NEW_PARKING_RATE', 'TEMPORARY_EXEMPTION_RATE'];

    /**
     * Headings left out for one country, by ISO code. Luxembourg repeats each of its 3% and 14% rates under the
     * article they rest on. Spain's 4% rate comes without a single product (see SUPPLEMENTS), and its 10% on energy
     * ended on 31 May 2026.
     */
    public const LEFT_OUT = [
        'LU' => ['EXEMPTION_SUPERREDUCED', 'NEW_PARKING_RATE'],
        'ES' => ['EXEMPTION_SUPERREDUCED', 'SUSTAINABLE_ENERGY'],
    ];

    /**
     * Rates TEDB lists without their goods, taken from the national tax authority. Spain: article 91.Dos of
     * Ley 37/1992 in the Agencia Tributaria's list for 2026, read on 21 December 2026.
     *
     * @var array<string, array{source: string, checked: string, type: string, rate: float, goods: array<string, string>}>
     */
    public const SUPPLEMENTS = [
        'ES' => [
            'source' => 'https://sede.agenciatributaria.gob.es/static_files/Sede/Tema/IVA/IVA_reperc/Tipos_IVA_2026.pdf',
            'checked' => '2026-12-21',
            'type' => 'super_reduced',
            'rate' => 4.0,
            'goods' => [
                'food' => 'Bread and bread flour, milk, cheese, eggs, fruit, vegetables, pulses, tubers and cereals in their natural state, and olive oil.',
                'books' => 'Books, newspapers and magazines, printed or digital, unless they are only or mainly advertising. Includes sheet music and maps.',
                'medicines' => 'Medicines for human use. Also sanitary towels, tampons, condoms and other non-medicinal contraceptives.',
                'medical-equipment' => 'Prostheses, orthoses and internal implants for people with a disability, wheelchairs and vehicles for people with reduced mobility, and the repair of both.',
                'social-housing' => 'Publicly protected housing under the special regime or publicly promoted, sold by its developer, with up to two garage spaces.',
                'home-care' => 'Remote assistance, home help, day and night centres and residential care, when the place is publicly funded.',
            ],
        ],
    ];

    /**
     * Rates whose note names a last day. The service keeps listing them after it, so the import ends them, and starts
     * the rate that follows when a law already sets it. The note must still hold the words given here.
     *
     * @var list<array{country: string, note: string, to: string, next: ?float}>
     */
    public const ENDINGS = [
        ['country' => 'AT', 'note' => 'From January 1, 2024, to March 30, 2025', 'to' => '2025-03-30', 'next' => null],
        // From 5% to 13% on 1 April 2027: Narodne novine 32/2026, as in ScheduledChanges.
        ['country' => 'HR', 'note' => 'made until March 31, 2027', 'to' => '2027-03-31', 'next' => 13.0],
        ['country' => 'BE', 'note' => '(01.01.2026 – 31.12.2030)', 'to' => '2030-12-31', 'next' => null],
    ];

    /**
     * The category of a TEDB heading, or null for one that names no goods: the standard rate and regional rates.
     */
    public static function slugFor(?string $heading): ?string
    {
        if ($heading === null || $heading === 'REGION') {
            return null;
        }

        foreach (self::HEADINGS as $slug => $headings) {
            if (in_array($heading, $headings, true)) {
                return $slug;
            }
        }

        return self::OTHER;
    }

    /**
     * Every category in reading order, the ones without a page of their own included.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [...array_keys(self::HEADINGS), self::OTHER];
    }

    /** Whether the category may have a page that compares the member states. */
    public static function comparable(string $slug): bool
    {
        return isset(self::HEADINGS[$slug]) && $slug !== self::ENERGY;
    }

    public static function name(string $slug, ?string $locale = null): string
    {
        return __('ui.goods.names.'.$slug, [], $locale);
    }

    /**
     * Several names in one line. They hold commas, so semicolons part them, and only the first keeps its capital
     * (German nouns keep theirs).
     *
     * @param  array<string, bool>  $slugs  True for a category that is only partly meant
     */
    public static function sentence(array $slugs): string
    {
        $names = array_map(
            fn (string $slug, bool $partly) => $partly ? __('ui.goods.partly', ['category' => self::name($slug)]) : self::name($slug),
            array_keys($slugs),
            $slugs,
        );

        return implode('; ', app()->getLocale() === 'de' ? $names : [array_shift($names), ...array_map(Str::lcfirst(...), $names)]);
    }
}
