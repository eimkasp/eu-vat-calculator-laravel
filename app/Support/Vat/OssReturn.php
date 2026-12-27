<?php

namespace App\Support\Vat;

use App\Models\Country;
use App\Models\VatRate;
use Carbon\CarbonImmutable;

/**
 * The figures of a One Stop Shop return: the taxable amount and the VAT per member state and rate, from a list of
 * sales to consumers. The page works them out in the browser (resources/js/oss.js, kept in step by
 * tests/Feature/OssReturnTest.php) so a visitor's sales never reach the server; the API and the MCP server use this.
 *
 * Rules: Directive 2006/112/EC, Articles 369f (due date), 369g (content) and 369h (currency).
 */
final class OssReturn
{
    /** Sales in one API or MCP request. */
    public const MAX_SALES = 1000;

    /** Quarters the page offers: the current one and the three years in which a return can still be corrected. */
    public const QUARTERS = 13;

    /** The scheme started on 1 July 2021. */
    private const FIRST_QUARTER = '2021-Q3';

    private const FIRST_DAY = '2021-07-01';

    /** The Commission's page on the return, and the consolidated Directive as it applies from 14 April 2025. */
    public const SOURCES = [
        'https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:02006L0112-20250414',
        'https://vat-one-stop-shop.ec.europa.eu/one-stop-shop/declare-and-pay-oss_en',
    ];

    /** Why a sale is not in the return, in the order they are checked. */
    public const REASONS = ['country', 'outside', 'home', 'date', 'quarter', 'amount', 'rate', 'unclear', 'currency', 'refunds'];

    /** One euro buys at least and at most this much of any currency. */
    private const EXCHANGE = [0.0001, 100_000_000];

    private const ISO3 = ['AUT' => 'AT', 'BEL' => 'BE', 'BGR' => 'BG', 'CYP' => 'CY', 'CZE' => 'CZ', 'DEU' => 'DE', 'DNK' => 'DK', 'EST' => 'EE', 'ESP' => 'ES', 'FIN' => 'FI', 'FRA' => 'FR', 'GRC' => 'GR', 'HRV' => 'HR', 'HUN' => 'HU', 'IRL' => 'IE', 'ITA' => 'IT', 'LTU' => 'LT', 'LUX' => 'LU', 'LVA' => 'LV', 'MLT' => 'MT', 'NLD' => 'NL', 'POL' => 'PL', 'PRT' => 'PT', 'ROU' => 'RO', 'SWE' => 'SE', 'SVN' => 'SI', 'SVK' => 'SK'];

    /** Other ways to write a member state. Article 7 of the Directive treats Monaco as France. */
    private const ALIASES = ['GR' => ['el'], 'FR' => ['mc', 'mco', 'monaco'], 'CZ' => ['czech republic', 'czechia'], 'NL' => ['holland', 'the netherlands']];

    /**
     * The member states by ISO code with their names in every site language and their rates over time.
     *
     * @return array<string, array{name: string, slug: string, names: list<string>, standard: list<array{rate: float, from: ?string, to: ?string}>, reduced: list<array{rate: float, from: ?string, to: ?string}>}>
     */
    public static function countries(): array
    {
        $codes = array_flip(self::ISO3);
        $locales = array_keys(config('translation.supported_languages'));
        $members = Country::query()->where('is_eu_member', true)->with('vatRateChanges')->get()->keyBy('iso_code');
        // Plain rows: a model for each of them would cost about as much as the rest of the list.
        $rates = VatRate::query()->toBase()->where('type', 'standard')->orderBy('id')->get(['country_id', 'type', 'rate', 'effective_from', 'effective_to'])->groupBy('country_id');
        $labels = $members->map(fn (Country $country) => $country->localizedName())->all();
        uasort($labels, (new \Collator(app()->getLocale()))->compare(...));

        return collect($labels)->map(function (string $label, string $iso) use ($codes, $locales, $members, $rates) {
            $country = $members[$iso];
            $name = (string) $country->name;
            $names = array_map(fn (string $locale) => Country::nameIn($locale, $iso, $name), $locales);

            return [
                'name' => $label,
                'slug' => $country->slug,
                'names' => array_values(array_unique(array_filter(array_map(self::normalize(...), [...$names, $name, $iso, $codes[$iso] ?? '', ...self::ALIASES[$iso] ?? []])))),
                'standard' => self::standardRates($country, $rates[$country->id] ?? []),
                'reduced' => ReducedRateHistory::periods($country),
            ];
        })->all();
    }

    /**
     * A quarter written as 2026-Q4, with its first and last day and the day the return is due; null when the scheme
     * did not exist yet or the rates are not known that far ahead.
     *
     * @return ?array{id: string, from: string, to: string, due: string}
     */
    public static function quarter(string $id): ?array
    {
        if (! preg_match('/^(\d{4})-Q([1-4])$/', $id, $part) || $id < self::FIRST_QUARTER) {
            return null;
        }

        $from = CarbonImmutable::create((int) $part[1], (int) $part[2] * 3 - 2, 1);

        return $from->isAfter(StandardRateHistory::lastDate()) ? null : [
            'id' => $id,
            'from' => $from->toDateString(),
            'to' => $from->endOfQuarter()->toDateString(),
            'due' => $from->endOfQuarter()->addDay()->endOfMonth()->toDateString(),
        ];
    }

    /**
     * The quarters to choose from, newest first. The second one is the last that has ended.
     *
     * @return list<array{id: string, from: string, to: string, due: string}>
     */
    public static function quarters(): array
    {
        $start = CarbonImmutable::today()->startOfQuarter();

        return collect(range(0, self::QUARTERS - 1))
            ->map(fn (int $back) => $start->subQuarters($back))
            ->map(fn (CarbonImmutable $from) => self::quarter($from->year.'-Q'.$from->quarter))
            ->filter()->values()->all();
    }

    /**
     * The ISO code of the member state a text names, "outside" for any other place and null when it names none.
     *
     * @param  array<string, array{names: list<string>}>  $countries
     */
    public static function findCountry(string $text, array $countries): ?string
    {
        $text = self::normalize($text);

        if ($text === '') {
            return null;
        }

        foreach ($countries as $iso => $country) {
            if (in_array($text, $country['names'], true)) {
                return $iso;
            }
        }

        return isset(self::regions()[$text]) ? 'outside' : null;
    }

    /**
     * @param  list<array{country: ?string, amount: ?float, date?: string|false|null, rate?: float|false|null, currency?: string|false|null}>  $sales  the country as findCountry() gives it; false for a date, rate or currency that could not be read
     * @param  array{from: string, to: string}  $quarter
     * @param  ?string  $home  ISO code of the seller's member state; sales there belong in the domestic return
     * @param  array<string, float>  $exchange  how much of a currency one euro buys on the last day of the quarter
     * @return array{rows: list<array{country: string, type: string, rate: float, sales: int, net: float, vat: float}>, net: float, vat: float, left_out: list<array{reason: string, sales: list<int>}>, currencies: list<string>}
     */
    public static function summarize(array $sales, array $countries, array $quarter, ?string $home = null, VatMode $mode = VatMode::Include, array $exchange = []): array
    {
        $groups = [];
        $leftOut = [];
        $currencies = [];

        foreach (array_values($sales) as $index => $sale) {
            $iso = $sale['country'] ?? null;
            $date = $sale['date'] ?? null;
            $rate = $sale['rate'] ?? null;
            $currency = $sale['currency'] ?? 'EUR';
            $match = isset($countries[$iso]) ? self::match($countries[$iso], $rate, $date ?: $quarter['from'], $date ?: $quarter['to']) : null;

            $reason = match (true) {
                $iso === null => 'country',
                ! isset($countries[$iso]) => 'outside',
                $iso === $home => 'home',
                $date === false => 'date',
                $date !== null && ($date < $quarter['from'] || $date > $quarter['to']) => 'quarter',
                ! isset($sale['amount']) => 'amount',
                $match === false => 'date',
                $match === null => 'rate',
                $currency === false => 'unclear',
                default => null,
            };

            if ($reason === null && $currency !== 'EUR') {
                $currencies[$currency] = true;
                $reason = ($exchange[$currency] ?? 0) > 0 ? null : 'currency';
            }

            if ($reason !== null) {
                $leftOut[$reason][] = $index + 1;

                continue;
            }

            $sign = $sale['amount'] < 0 ? -1 : 1;
            $result = VatCalculation::make(abs($sale['amount']), $match['rate'], $mode);
            $key = number_format(100 - $match['rate'], 3).$match['type'];
            $group = $groups[$iso][$key] ?? [...$match, 'sales' => [], 'sums' => []];
            $sums = $group['sums'][$currency] ?? ['net' => 0.0, 'vat' => 0.0];
            $group['sales'][] = $index + 1;
            $group['sums'][$currency] = ['net' => round($sums['net'] + $sign * $result->net, 2), 'vat' => round($sums['vat'] + $sign * $result->vat, 2)];
            $groups[$iso][$key] = $group;
        }

        $rows = [];

        foreach (array_keys($countries) as $iso) {
            $own = [];

            foreach ($groups[$iso] ?? [] as $key => $group) {
                $row = ['country' => $iso, 'type' => $group['type'], 'rate' => $group['rate'], 'sales' => count($group['sales']), 'net' => 0.0, 'vat' => 0.0];

                foreach ($group['sums'] as $currency => $sums) {
                    $divisor = $currency === 'EUR' ? 1 : $exchange[$currency];
                    $row['net'] = round($row['net'] + round($sums['net'] / $divisor, 2), 2);
                    $row['vat'] = round($row['vat'] + round($sums['vat'] / $divisor, 2), 2);
                }

                // A return cannot carry a negative supply: refunds of an earlier quarter go in its corrections.
                if ($row['net'] < 0) {
                    $leftOut['refunds'] = [...$leftOut['refunds'] ?? [], ...$group['sales']];
                } else {
                    $own[$key] = $row;
                }
            }

            ksort($own, SORT_STRING);
            array_push($rows, ...array_values($own));
        }

        return [
            'rows' => $rows,
            'net' => round(array_sum(array_column($rows, 'net')), 2),
            'vat' => round(array_sum(array_column($rows, 'vat')), 2),
            'left_out' => collect(self::REASONS)
                ->filter(fn (string $reason) => isset($leftOut[$reason]))
                ->map(fn (string $reason) => ['reason' => $reason, 'sales' => collect($leftOut[$reason])->sort()->values()->all()])
                ->values()->all(),
            'currencies' => collect($currencies)->keys()->sort()->values()->all(),
        ];
    }

    /**
     * The request the API and the MCP server take, as a JSON schema.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['quarter', 'home', 'sales'],
            'properties' => [
                'quarter' => ['type' => 'string', 'pattern' => '^\\d{4}-Q[1-4]$', 'description' => 'The quarter of the return, such as 2026-Q4.'],
                'home' => ['type' => 'string', 'description' => 'The country the seller is established in: name or ISO code, or non-eu. Sales to consumers there are left out, because they belong in the domestic return.'],
                'sales' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => self::MAX_SALES,
                    'description' => 'Sales to consumers, or totals of sales with the same country, rate and currency.',
                    'items' => [
                        'type' => 'object',
                        'required' => ['country', 'amount'],
                        'properties' => [
                            'country' => ['type' => 'string', 'description' => 'The country the goods arrive in or the customer lives in: name or ISO code.'],
                            'amount' => ['type' => 'number', 'description' => 'Negative for a refund.'],
                            'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Optional. Sales outside the quarter are left out, and the rate of this day applies. A sale without a date counts as one of the quarter, and is left out when the standard rate changed during it.'],
                            'rate' => ['type' => 'number', 'description' => 'Optional. The VAT rate in percent when it is not the standard one, such as 7.'],
                            'currency' => ['type' => 'string', 'default' => 'EUR', 'description' => 'ISO code of the currency.'],
                        ],
                    ],
                ],
                'prices_include_vat' => ['type' => 'boolean', 'default' => true],
                'exchange_rates' => ['type' => 'object', 'additionalProperties' => ['type' => 'number'], 'description' => 'How much of each other currency one euro buys: the European Central Bank\'s rate on the last day of the quarter, or on the next day that has one, such as {"PLN": 4.25}.'],
            ],
        ];
    }

    /**
     * The answer of the API and the MCP server, or a sentence on what is wrong with the request.
     *
     * @param  array<string, mixed>  $input  quarter, home, sales, prices_include_vat, exchange_rates
     * @return array<string, mixed>|string
     */
    public static function answer(array $input): array|string
    {
        $quarter = is_string($input['quarter'] ?? null) ? self::quarter($input['quarter']) : null;
        $sales = $input['sales'] ?? null;
        $exchange = $input['exchange_rates'] ?? [];
        $including = filter_var($input['prices_include_vat'] ?? true, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        $countries = self::countries();
        $home = is_string($input['home'] ?? null) ? $input['home'] : '';
        $seller = strtolower(trim($home)) === 'non-eu' ? 'outside' : self::findCountry($home, $countries);

        if ($quarter === null) {
            return '"quarter" must be a quarter such as 2026-Q4, from 2021-Q3 on.';
        }

        if ($seller === null) {
            return '"home" must be the country the seller is established in, or non-eu. Sales to consumers there belong in the domestic return.';
        }

        if (! is_array($sales) || ! array_is_list($sales) || $sales === [] || count($sales) > self::MAX_SALES) {
            return '"sales" must be a list of 1 to '.self::MAX_SALES.' sales. Add up sales with the same country, rate and currency when there are more.';
        }

        if ($including === null || ! is_array($exchange) || array_filter($exchange, fn (mixed $rate) => ! is_numeric($rate) || $rate < self::EXCHANGE[0] || $rate > self::EXCHANGE[1]) !== []) {
            return '"prices_include_vat" must be true or false, and "exchange_rates" how much of each currency one euro buys, such as {"PLN": 4.25}.';
        }

        $lines = [];

        foreach ($sales as $index => $sale) {
            $currency = strtoupper((string) (is_scalar($sale['currency'] ?? 'EUR') ? $sale['currency'] ?? 'EUR' : '?'));

            if (! is_array($sale) || ! is_string($sale['country'] ?? null) || ! is_numeric($sale['amount'] ?? null) || abs((float) $sale['amount']) > VatCalculation::MAX_AMOUNT || ! preg_match('/^[A-Z]{3}$/', $currency)) {
                return 'Sale '.($index + 1).' needs a "country", an "amount" as a number and, when it is not in euro, a "currency" such as PLN.';
            }

            $lines[] = [
                'country' => self::findCountry($sale['country'], $countries),
                'amount' => (float) $sale['amount'],
                'date' => isset($sale['date']) ? (StandardRateHistory::parseDate($sale['date'])?->toDateString() ?? false) : null,
                'rate' => isset($sale['rate']) ? (is_numeric($sale['rate']) ? (float) $sale['rate'] : false) : null,
                'currency' => $currency,
            ];
        }

        $result = self::summarize($lines, $countries, $quarter, $seller, $including ? VatMode::Include : VatMode::Exclude, array_change_key_case(array_map(floatval(...), $exchange), CASE_UPPER));

        return [
            'quarter' => $quarter,
            'currency' => 'EUR',
            'rows' => array_map(fn (array $row) => [
                'country' => ['iso_code' => $row['country'], 'name' => $countries[$row['country']]['name']],
                'rate_type' => $row['type'],
                'rate' => $row['rate'],
                'sales' => $row['sales'],
                'taxable_amount' => $row['net'],
                'vat' => $row['vat'],
            ], $result['rows']),
            'taxable_amount' => $result['net'],
            'vat' => $result['vat'],
            'left_out' => array_map(fn (array $group) => ['reason' => $group['reason'], 'meaning' => __('ui.oss.reasons.'.$group['reason'], [], 'en'), 'sales' => $group['sales']], $result['left_out']),
            'limits' => __('ui.oss.limits', [], 'en'),
            'sources' => self::SOURCES,
        ];
    }

    /**
     * The rate that applied between the two days: the standard one, or the one the sale names when the country had it.
     * Null when there is none, and false when the standard rate changed in between, so the sale needs a date.
     *
     * @return array{type: string, rate: float}|false|null
     */
    private static function match(array $country, float|false|null $rate, string $from, string $to): array|false|null
    {
        $found = [];

        foreach ($rate === null ? ['standard'] : ['standard', 'reduced'] as $type) {
            foreach ($country[$type] as $period) {
                if (($period['from'] ?? '') <= $to && ($period['to'] ?? $to) >= $from && ($rate === null || ($rate !== false && abs($period['rate'] - $rate) < 0.001))) {
                    $found[] = ['type' => $type, 'rate' => $period['rate']];
                }
            }
        }

        return $rate === null && count(array_unique(array_column($found, 'rate'), SORT_REGULAR)) > 1 ? false : ($found[0] ?? null);
    }

    /**
     * The standard rates since the scheme started. A rate without a recorded first day counts from today, because
     * nothing says it applied earlier.
     *
     * @param  iterable<object>  $rates  the country's rows of vat_rates
     * @return list<array{rate: float, from: string, to: ?string}>
     */
    private static function standardRates(Country $country, iterable $rates): array
    {
        return collect(StandardRateHistory::toArray($country, $rates))
            ->filter(fn (array $period) => $period['to'] === null || $period['to'] >= self::FIRST_DAY)
            ->map(fn (array $period) => ['from' => $period['from'] ?? CarbonImmutable::today()->toDateString()] + $period)
            ->values()->all();
    }

    /** As normalizeSearch() in resources/js/vat.js: lower case, without accents. */
    private static function normalize(string $text): string
    {
        return trim(mb_strtolower(preg_replace('/[\x{0300}-\x{036f}]/u', '', \Normalizer::normalize($text, \Normalizer::FORM_D) ?: '')));
    }

    /**
     * Every place with an ISO code, by code and by English name.
     *
     * @return array<string, true>
     */
    private static function regions(): array
    {
        static $regions = [];

        if ($regions === []) {
            foreach (range('A', 'Z') as $first) {
                foreach (range('A', 'Z') as $second) {
                    $name = \Locale::getDisplayRegion('und_'.$first.$second, 'en');

                    if ($name && $name !== $first.$second && ! in_array($first.$second, ['EU', 'EZ', 'UN', 'ZZ', 'XA', 'XB'], true)) {
                        $regions[strtolower($first.$second)] = $regions[self::normalize($name)] = true;
                    }
                }
            }
        }

        return $regions;
    }
}
