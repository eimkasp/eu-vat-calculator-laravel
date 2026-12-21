<?php

namespace App\Support\Vat;

use App\Models\Country;

/**
 * Whose VAT applies to a sale: the general place-of-supply rules of the VAT Directive (2006/112/EC) for a seller
 * established in one country whose goods leave from there. The articles behind each case were read in the
 * consolidated text of 14 April 2025 and compared with the one that applies from 1 January 2027 on 21 December 2026.
 */
final readonly class CrossBorderVat
{
    /** Stands for every country outside the EU. */
    public const OUTSIDE = 'non-eu';

    /** Other ways to name a country. Article 7 of the Directive treats Monaco as France. */
    private const ALIASES = ['EL' => 'GR', 'UK' => 'GB', 'CZECHIA' => 'CZ', 'MC' => 'FR', 'MONACO' => 'FR'];

    public const SUPPLIES = ['goods', 'digital', 'services'];

    /** Yearly sales of goods and digital services to consumers in other EU countries, without VAT (Article 59c). */
    public const THRESHOLD = 10000;

    /** The highest value of a consignment that the Import One Stop Shop accepts. */
    public const IMPORT_SCHEME_LIMIT = 150;

    /** The seller charges VAT, the customer declares it, no EU VAT is due, or VAT is due on import. */
    public const OUTCOMES = ['charge', 'customer', 'none', 'import'];

    /** The consolidated Directive on EUR-Lex, by the first day each text applies. */
    private const DIRECTIVE = ['2027-01-01' => '02006L0112-20270101', '2025-04-14' => '02006L0112-20250414'];

    private const PLACE = 'https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/place-taxation_en';

    private const LIABLE = 'https://taxation-customs.ec.europa.eu/taxation/vat/vat-directive/persons-liable-vat_en';

    private const OSS = 'https://vat-one-stop-shop.ec.europa.eu/one-stop-shop_en';

    /**
     * @param  ?Country  $country  the member state whose VAT applies, whoever pays it
     * @param  list<string>  $articles  of the VAT Directive
     * @param  ?string  $scheme  the One Stop Shop scheme that can report the VAT: union, non_union or import
     */
    private function __construct(
        public string $case,
        public string $outcome,
        public ?Country $country,
        public array $articles,
        public ?string $scheme,
        public ?Country $seller,
        public ?Country $customer,
        public bool $business,
        public string $supply,
        public bool $overThreshold,
    ) {}

    /**
     * A country outside the EU counts as null.
     */
    public static function decide(?Country $seller, ?Country $customer, bool $business, string $supply, bool $overThreshold = false): self
    {
        $seller = $seller?->is_eu_member ? $seller : null;
        $customer = $customer?->is_eu_member ? $customer : null;
        $goods = $supply === 'goods';
        $digital = $supply === 'digital';

        [$case, $outcome, $country, $articles, $scheme] = match (true) {
            ! $seller && ! $customer => ['outside', 'none', null, [], null],

            $seller && $customer && $seller->is($customer) => ['domestic', 'charge', $seller, [match (true) {
                $goods => '32',
                $business => '44',
                $digital => '58',
                default => '45',
            }], null],

            $seller && $customer && $business => $goods
                ? ['goods_to_business', 'customer', $customer, ['138', '200', '262'], null]
                : ['service_to_business', 'customer', $customer, ['44', '196', '262'], null],

            $seller && $customer && $supply === 'services' => ['service_to_consumer', 'charge', $seller, ['45'], null],
            $seller && $customer && $overThreshold => ['consumer_over', 'charge', $customer, [$goods ? '33' : '58', '59c'], 'union'],
            $seller && $customer => ['consumer_under', 'charge', $seller, [$goods ? '32' : '45', '59c'], null],

            $seller && $goods => ['export', 'none', null, ['146'], null],
            $seller && $business => ['service_to_business_outside', 'none', null, ['44'], null],
            $seller && $digital => ['digital_to_consumer_outside', 'none', null, ['58'], null],
            (bool) $seller => ['service_to_consumer_outside', 'charge', $seller, ['45', '59'], null],

            $goods && $business => ['import_business', 'import', $customer, ['30', '60', '201'], null],
            $goods => ['import_consumer', 'import', $customer, ['33', '60'], 'import'],
            $business => ['service_from_outside_to_business', 'customer', $customer, ['44', '196'], null],
            $digital => ['digital_from_outside', 'charge', $customer, ['58'], 'non_union'],
            default => ['service_from_outside_to_consumer', 'none', null, ['45'], null],
        };

        return new self($case, $outcome, $country, $articles, $scheme, $seller, $customer, $business, $supply, $overThreshold);
    }

    /**
     * The country an API or MCP request names: null for non-eu, false when it is unknown.
     */
    public static function findCountry(string $query): Country|null|false
    {
        $query = trim($query);

        if (strtolower($query) === self::OUTSIDE) {
            return null;
        }

        $code = self::ALIASES[strtoupper($query)] ?? strtoupper($query);

        return Country::query()
            ->where('iso_code', $code)
            ->orWhere('slug', strtolower($query))
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($query)])
            ->first() ?? false;
    }

    /** Whether the yearly limit for sales to consumers decides the answer. */
    public function dependsOnThreshold(): bool
    {
        return in_array($this->case, ['consumer_under', 'consumer_over'], true);
    }

    public function rate(): ?float
    {
        return $this->country ? (float) $this->country->standard_rate : null;
    }

    /** The VAT the seller adds to a net amount; null when the seller charges none. */
    public function calculation(float $net): ?VatCalculation
    {
        return $this->outcome === 'charge' ? VatCalculation::make($net, $this->rate(), VatMode::Exclude) : null;
    }

    public function reason(?string $locale = null): string
    {
        // A seller outside the EU follows the same rule for services; only the answer differs.
        $key = match ($this->case) {
            'service_from_outside_to_business' => 'service_to_business',
            'service_from_outside_to_consumer' => 'service_to_consumer',
            default => $this->case,
        };

        return __('ui.cross.reasons.'.$key, [
            'limit' => Money::format(self::THRESHOLD, 'EUR', $locale, 0),
            'parcel' => Money::format(self::IMPORT_SCHEME_LIMIT, 'EUR', $locale, 0),
        ], $locale);
    }

    /** Services tied to a place (property, events, travel) follow that place, wherever the two sides are. */
    public function hasServiceExceptions(): bool
    {
        return $this->supply === 'services';
    }

    /** Whether the invoice needs both VAT numbers and the sale goes in the EC Sales List (Articles 226 and 262). */
    public function needsVatNumbers(): bool
    {
        return in_array($this->case, ['goods_to_business', 'service_to_business'], true);
    }

    /**
     * The words the seller's invoice needs, by language: the seller's languages first, then the customer's.
     *
     * @return array<string, string>
     */
    public function invoiceWording(): array
    {
        return match ($this->case) {
            'service_to_business' => $this->wordingOf($this->seller) + $this->wordingOf($this->customer),
            'goods_to_business' => ['' => 'Art. 138, 2006/112/EC'],
            'export' => ['' => 'Art. 146, 2006/112/EC'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public function sources(string $locale = 'en'): array
    {
        $text = collect(self::DIRECTIVE)->first(fn (string $text, string $from) => $from <= today()->toDateString());

        return array_values(array_filter([
            $this->articles ? 'https://eur-lex.europa.eu/legal-content/'.strtoupper($locale).'/TXT/?uri=CELEX:'.$text : null,
            $this->articles ? self::PLACE : null,
            $this->outcome === 'customer' || $this->outcome === 'import' ? self::LIABLE : null,
            $this->dependsOnThreshold() || $this->scheme ? self::OSS : null,
        ]));
    }

    /**
     * The answer as the API and the MCP server return it, in English.
     *
     * @return array<string, mixed>
     */
    public function toArray(?float $amount = null): array
    {
        $calculation = $amount === null ? null : $this->calculation($amount);

        return [
            'seller' => $this->seller?->iso_code ?? self::OUTSIDE,
            'customer' => $this->customer?->iso_code ?? self::OUTSIDE,
            'customer_type' => $this->business ? 'business' : 'consumer',
            'supply' => $this->supply,
            'over_threshold' => $this->dependsOnThreshold() ? $this->overThreshold : null,
            'case' => $this->case,
            'outcome' => $this->outcome,
            'seller_charges_vat' => $this->outcome === 'charge',
            'vat_country' => $this->country ? ['name' => $this->country->name, 'iso_code' => $this->country->iso_code] : null,
            'standard_rate' => $this->rate(),
            'net' => $calculation?->net,
            'vat' => $calculation?->vat,
            'gross' => $calculation?->gross,
            'reason' => $this->reason('en').($this->needsVatNumbers() ? ' '.__('ui.cross.numbers', [], 'en') : ''),
            'exceptions' => $this->hasServiceExceptions() ? __('ui.cross.exceptions', [], 'en') : null,
            'limits' => __('ui.cross.limits', [], 'en'),
            'invoice_wording' => array_values($this->invoiceWording()),
            'one_stop_shop' => $this->scheme,
            'articles' => $this->articles,
            'sources' => $this->sources(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function wordingOf(?Country $country): array
    {
        return $country ? config('reverse-charge-wording.'.$country->iso_code, []) : [];
    }
}
