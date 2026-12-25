<?php

namespace App\Support\Mcp;

use App\Support\Vat\CrossBorderVat;
use App\Support\Vat\GoodsCategories;
use App\Support\Vat\OssReturn;
use stdClass;

/**
 * The one description of the public MCP server, shared by the JSON-RPC endpoint,
 * the discovery documents and the /mcp-server page so they never drift apart.
 */
final class VatMcpServer
{
    public const NAME = 'eu-vat-info';

    public const TITLE = 'EU VAT Info';

    public const VERSION = '1.5.0';

    /** Newest first; the first entry is offered when a client asks for a version this server does not speak. */
    public const PROTOCOL_VERSIONS = ['2025-06-18', '2025-03-26', '2024-11-05'];

    public const REQUESTS_PER_MINUTE = 120;

    public const VIES_CHECKS_PER_MINUTE = 20;

    /** The server's name in the Server Card: reverse DNS of the domain, a slash and the server name. */
    public const CARD_NAME = 'info.eu-vat/'.self::NAME;

    /** The AI Catalog identifier, urn:air:{publisher}:{name}:{kind}. */
    public const CATALOG_IDENTIFIER = 'urn:air:eu-vat.info:'.self::NAME.':mcp';

    public const CARD_SCHEMA = 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json';

    public const CARD_MEDIA_TYPE = 'application/mcp-server-card+json';

    public const CATALOG_MEDIA_TYPE = 'application/ai-catalog+json';

    /** The published AI Catalog version. It becomes "1.0" only once that specification is final. */
    public const CATALOG_SPEC_VERSION = '0.9';

    /** The Server Card allows 100 characters; description() is longer. */
    public const SUMMARY = 'Free, read-only EU VAT rates, VAT calculations, rate changes and VIES VAT number checks.';

    public static function endpoint(): string
    {
        return rtrim((string) (config('seo.canonical_url') ?: config('app.url')), '/').'/api/mcp';
    }

    /** The location the Server Card extension reserves: the endpoint followed by /server-card. */
    public static function cardUrl(): string
    {
        return self::endpoint().'/server-card';
    }

    /**
     * The Server Card (SEP-2127): identity and where to connect. It lists no tools; clients ask the server.
     *
     * @return array<string, mixed>
     */
    public static function card(): array
    {
        $site = substr(self::endpoint(), 0, -strlen('/api/mcp'));

        return [
            '$schema' => self::CARD_SCHEMA,
            'name' => self::CARD_NAME,
            'title' => self::TITLE,
            'version' => self::VERSION,
            'description' => self::SUMMARY,
            'websiteUrl' => $site.'/mcp-server',
            'repository' => ['url' => 'https://github.com/eimkasp/eu-vat-calculator-laravel', 'source' => 'github'],
            'icons' => [['src' => $site.'/brand/eu-vat-info-mark.svg', 'mimeType' => 'image/svg+xml', 'sizes' => ['any']]],
            'remotes' => [[
                'type' => 'streamable-http',
                'url' => self::endpoint(),
                'supportedProtocolVersions' => self::PROTOCOL_VERSIONS,
            ]],
        ];
    }

    /**
     * The AI Catalog that points at the Server Card, for discovery from the domain alone.
     *
     * @return array<string, mixed>
     */
    public static function aiCatalog(): array
    {
        return [
            'specVersion' => self::CATALOG_SPEC_VERSION,
            'entries' => [[
                'identifier' => self::CATALOG_IDENTIFIER,
                'type' => self::CARD_MEDIA_TYPE,
                'url' => self::cardUrl(),
            ]],
        ];
    }

    public static function latestProtocolVersion(): string
    {
        return self::PROTOCOL_VERSIONS[0];
    }

    public static function negotiate(mixed $requested): string
    {
        return is_string($requested) && in_array($requested, self::PROTOCOL_VERSIONS, true)
            ? $requested
            : self::latestProtocolVersion();
    }

    public static function description(): string
    {
        return 'Free, read-only MCP server with live EU VAT rates, VAT calculations, rate changes and VIES VAT number validation for the 27 EU member states and five other European countries.';
    }

    public static function instructions(): string
    {
        return 'Use these tools for current EU VAT rates, the rate of particular goods and services, VAT calculations, recorded and upcoming rate changes, and VIES VAT number checks. '
            .'Rates come from European Commission data and are updated every week; each result carries its last update time, and for EU countries the last time its figures matched the Commission\'s database (last_checked). '
            .'Countries can be given as an English name, an ISO code (Greece accepts EL, the United Kingdom UK) or a slug such as czech-republic. '
            .'Amounts are in the country\'s own currency. VAT treatment depends on the goods or services and the customer, so present results as reference data rather than tax advice.';
    }

    /**
     * @return list<array{name: string, title: string, description: string, inputSchema: array<string, mixed>, annotations: array<string, mixed>}>
     */
    public static function tools(): array
    {
        $country = [
            'type' => 'string',
            'description' => 'Country name (Germany), ISO code (DE; Greece also accepts EL) or slug (germany).',
        ];

        return [
            self::tool(
                'get_all_vat_rates',
                'Get all VAT rates',
                'Current standard, reduced, super-reduced and parking VAT rates for every EU member state and five other European countries, with currency and last update time.',
                [],
            ),
            self::tool(
                'get_country_vat_rate',
                'Get a country\'s VAT rates',
                'Current VAT rates, currency, VAT number format and last update time for one country, with every recorded standard rate and its dates, newest first.',
                ['country' => $country],
                ['country'],
            ),
            self::tool(
                'get_vat_rates_by_category',
                'Get VAT rates by goods and services',
                'Which VAT rate EU countries apply to a category of goods or services, such as food, books, hotels or medicines. Give a category to compare the countries, a country to list its categories, or both for the full notes of the source. Without either it lists the categories. A rate often covers only some goods of a category, as "covers" or "notes" says, so read it before you call the rate the country\'s rate for the category. A rate of 0 means zero-rated or exempt. A country under "not_listed" applies its standard rate, unless the goods are exempt there.',
                [
                    'category' => ['type' => 'string', 'enum' => GoodsCategories::all(), 'description' => 'Optional. The category of goods or services.'],
                    'country' => array_merge($country, ['description' => 'Optional. One EU country, given as a name, ISO code or slug.']),
                ],
            ),
            self::tool(
                'calculate_vat',
                'Calculate VAT',
                'Add VAT to a net amount or extract it from a gross amount at a country\'s standard, reduced, super-reduced or parking rate, or at the standard rate of a past or future day.',
                [
                    'amount' => ['type' => 'number', 'minimum' => 0, 'description' => 'Amount in the country\'s currency.'],
                    'country' => $country,
                    'mode' => ['type' => 'string', 'enum' => ['add', 'remove'], 'default' => 'add', 'description' => 'add: the amount is net and VAT is added. remove: the amount is gross and VAT is extracted.'],
                    'rate_type' => ['type' => 'string', 'enum' => ['standard', 'reduced', 'super_reduced', 'parking'], 'default' => 'standard', 'description' => 'Which rate to apply. reduced uses the lowest reduced rate.'],
                    'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Optional. Use the standard rate that applied on this day (YYYY-MM-DD), up to 12 months ahead. Works with rate_type standard only.'],
                ],
                ['amount', 'country'],
            ),
            self::tool(
                'get_vat_treatment',
                'Find which VAT applies to a sale',
                'Which country\'s VAT applies to a sale, its standard rate, whether the seller or the customer pays it, and what the invoice must mention, under the general rules of the EU VAT Directive for goods that leave from the seller\'s country. Always tell the user what "exceptions" and "limits" say. The rate is the standard one: check get_vat_rates_by_category when the goods or service may have a reduced rate.',
                [
                    'from' => array_merge($country, ['description' => 'The seller\'s country as a name, ISO code or slug, or non-eu for any country outside the EU.']),
                    'to' => array_merge($country, ['description' => 'The customer\'s country, written the same way.']),
                    'customer' => ['type' => 'string', 'enum' => ['consumer', 'business'], 'description' => 'business: a company that buys for its business. In another EU country it should have a valid VAT number.'],
                    'supply' => ['type' => 'string', 'enum' => CrossBorderVat::SUPPLIES, 'description' => 'digital: telecom, broadcasting and electronic services such as software, apps, streaming and downloads. services: every other service.'],
                    'over_threshold' => ['type' => 'boolean', 'default' => false, 'description' => 'Whether the seller sells goods and digital services worth more than EUR 10,000 a year to consumers in other EU countries, this year or last year. It matters only when "over_threshold" in the answer is not null: ask the user then.'],
                    'amount' => ['type' => 'number', 'minimum' => 0, 'description' => 'Optional. The net amount, to calculate the VAT the seller charges.'],
                ],
                ['from', 'to', 'customer', 'supply'],
            ),
            self::tool(
                'compare_vat_rates',
                'Compare VAT rates',
                'Side-by-side VAT rates for two to ten countries.',
                ['countries' => ['type' => 'array', 'items' => $country, 'minItems' => 2, 'maxItems' => 10, 'description' => 'Countries to compare.']],
                ['countries'],
            ),
            self::tool(
                'prepare_oss_return',
                'Prepare an OSS return',
                'Works out the taxable amount and the VAT per EU country and rate for a quarter\'s One Stop Shop (OSS) return, from a list of sales to consumers. Send the country, date and amount of each sale only, never names, addresses or order numbers. Tell the user which sales were left out and why, and what "limits" says.',
                OssReturn::schema()['properties'],
                OssReturn::schema()['required'],
            ),
            self::tool(
                'get_vat_rate_changes',
                'Get VAT rate changes',
                'Recorded and upcoming VAT rate changes with old and new rates and the date each takes effect, newest first, or soonest first for upcoming changes. When "applies_to" is set, only those goods or services change rate and the country\'s list of rates stays the same.',
                [
                    'country' => array_merge($country, ['description' => 'Optional. Only changes in this country, given as a name, ISO code or slug.']),
                    'upcoming_only' => ['type' => 'boolean', 'default' => false, 'description' => 'Only changes that take effect today or later.'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20, 'description' => 'Maximum number of changes to return.'],
                ],
            ),
            self::tool(
                'validate_vat_number',
                'Validate an EU VAT number',
                'Check an EU VAT number against the European Commission\'s VIES service. Returns whether it is valid and, where the member state publishes them, the registered name and address.',
                [
                    'country_code' => ['type' => 'string', 'pattern' => '^[A-Za-z]{2}$', 'description' => 'Two-letter prefix of the VAT number, such as DE or FR. Greece uses EL.'],
                    'vat_number' => ['type' => 'string', 'description' => 'The VAT number, with or without the country prefix.'],
                ],
                ['country_code', 'vat_number'],
                openWorld: true,
            ),
        ];
    }

    /**
     * @return list<string>
     */
    public static function toolNames(): array
    {
        return array_column(self::tools(), 'name');
    }

    /**
     * @param  array<string, array<string, mixed>>  $properties
     * @param  list<string>  $required
     */
    private static function tool(
        string $name,
        string $title,
        string $description,
        array $properties,
        array $required = [],
        bool $openWorld = false,
    ): array {
        $schema = [
            'type' => 'object',
            'properties' => $properties === [] ? new stdClass : $properties,
            'additionalProperties' => false,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return [
            'name' => $name,
            'title' => $title,
            'description' => $description,
            'inputSchema' => $schema,
            'annotations' => [
                'title' => $title,
                'readOnlyHint' => true,
                'destructiveHint' => false,
                'idempotentHint' => true,
                'openWorldHint' => $openWorld,
            ],
        ];
    }
}
