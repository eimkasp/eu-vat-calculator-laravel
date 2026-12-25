<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Services\Seo\VatCategorySeoService;
use App\Services\ViesValidationService;
use App\Support\Vat\CrossBorderVat;
use App\Support\Vat\OssReturn;
use App\Support\Vat\StandardRateHistory;
use App\Support\Vat\VatCalculation;
use App\Support\Vat\VatMode;
use App\Support\Vat\VatNumberFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class V1Controller extends Controller
{
    /**
     * GET /api/v1 — API index with links to all v1 endpoints.
     */
    public function index(): JsonResponse
    {
        $baseUrl = rtrim(config('app.url'), '/');

        return response()->json([
            'name' => 'EU VAT Info API',
            'version' => 'v1',
            'description' => 'Free EU VAT rates, calculator, and VIES validation for all 27 member states.',
            'documentation' => $baseUrl.'/api/v1/openapi.json',
            'endpoints' => [
                'countries' => $baseUrl.'/api/v1/countries',
                'country' => $baseUrl.'/api/v1/countries/{slug}',
                'country_categories' => $baseUrl.'/api/v1/countries/{slug}/categories',
                'categories' => $baseUrl.'/api/v1/categories',
                'category' => $baseUrl.'/api/v1/categories/{slug}',
                'country_history' => $baseUrl.'/api/v1/countries/{slug}/history',
                'calculate' => $baseUrl.'/api/v1/calculate',
                'cross_border' => $baseUrl.'/api/v1/cross-border',
                'oss_return' => $baseUrl.'/api/v1/oss-return',
                'validate' => $baseUrl.'/api/v1/validate',
            ],
        ]);
    }

    /**
     * GET /api/v1/countries — All EU countries with VAT rates.
     */
    public function countries(): JsonResponse
    {
        $countries = Cache::remember('api_v1_countries', 600, function () {
            return Country::orderBy('name')
                ->get()
                ->map(fn (Country $c) => $this->formatCountry($c))
                ->values();
        });

        return response()->json(['data' => $countries]);
    }

    /**
     * GET /api/v1/countries/{slug} — Single country by slug or ISO code.
     */
    public function country(string $slug): JsonResponse
    {
        $country = Cache::remember("api_v1_country_{$slug}", 600, function () use ($slug) {
            return Country::where('slug', $slug)
                ->orWhere('iso_code', strtoupper($slug))
                ->firstOrFail();
        });

        return response()->json(['data' => $this->formatCountry($country)]);
    }

    /**
     * GET /api/v1/categories — The categories of goods and services with listed rates.
     */
    public function categories(VatCategorySeoService $goods): JsonResponse
    {
        return response()->json(['data' => $goods->categoryIndex()]);
    }

    /**
     * GET /api/v1/categories/{slug} — The rates each EU country lists for one category of goods and services.
     */
    public function category(string $slug, VatCategorySeoService $goods): JsonResponse
    {
        $data = $goods->categoryData($slug);

        return $data === null
            ? response()->json(['error' => 'Category not found.'], 404)
            : response()->json(['data' => $data]);
    }

    /**
     * GET /api/v1/countries/{slug}/categories — One EU country's rates by category of goods and services.
     */
    public function countryCategories(string $slug, VatCategorySeoService $goods): JsonResponse
    {
        $country = Country::where('slug', $slug)->orWhere('iso_code', strtoupper($slug))->first();
        $data = $country ? $goods->countryData($country) : null;

        return $data === null
            ? response()->json(['error' => 'No rates by goods and services for this country.'], 404)
            : response()->json(['data' => $data]);
    }

    /**
     * GET /api/v1/countries/{slug}/history — Every recorded standard rate of a country with its dates.
     */
    public function history(string $slug): JsonResponse
    {
        $country = Country::with(['vatRates', 'vatRateChanges'])
            ->where('slug', $slug)
            ->orWhere('iso_code', strtoupper($slug))
            ->firstOrFail();

        return response()->json([
            'data' => [
                'country' => $country->name,
                'iso_code' => $country->iso_code,
                'rate_type' => 'standard',
                'periods' => StandardRateHistory::toArray($country),
            ],
        ]);
    }

    /**
     * GET /api/v1/calculate — Calculate VAT for an amount and country.
     */
    public function calculate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:0|max:999999999',
            'country' => 'required|string|max:50',
            'rate_type' => 'sometimes|string|in:standard,reduced,super_reduced,parking',
            'mode' => 'sometimes|string|in:add,remove',
            'date' => 'sometimes|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:'.StandardRateHistory::lastDate()->toDateString(),
        ]);

        $country = Country::where('slug', $validated['country'])
            ->orWhere('iso_code', strtoupper($validated['country']))
            ->orWhere('name', $validated['country'])
            ->first();

        if (! $country) {
            return response()->json(['error' => 'Country not found.'], 404);
        }

        $rateType = $validated['rate_type'] ?? 'standard';
        $mode = $validated['mode'] ?? 'add';
        $amount = (float) $validated['amount'];

        $rate = $country->rateForType($rateType);
        $date = StandardRateHistory::parseDate($validated['date'] ?? null);
        $period = null;

        if ($date && $rateType !== 'standard') {
            return response()->json([
                'error' => "A date works with the standard rate only: earlier {$rateType} rates are not recorded.",
            ], 422);
        }

        if ($date) {
            $period = StandardRateHistory::on($country, $date);
            $rate = $period['rate'] ?? null;
        }

        if ($rate === null) {
            return response()->json([
                'error' => $date
                    ? "No standard rate is recorded for {$country->name} on {$date->toDateString()}."
                    : "Rate type '{$rateType}' is not available for {$country->name}.",
            ], 422);
        }

        $calculation = VatCalculation::make($amount, $rate, $mode === 'remove' ? VatMode::Include : VatMode::Exclude);
        $net = $calculation->net;
        $vat = $calculation->vat;
        $gross = $calculation->gross;

        return response()->json([
            'data' => [
                'country' => $country->name,
                'iso_code' => $country->iso_code,
                'rate_type' => $rateType,
                'rate' => $rate,
                'mode' => $mode,
                'amount' => $amount,
                'net' => $net,
                'vat' => $vat,
                'gross' => $gross,
                'currency' => $country->currencyCode(),
            ] + ($period ? [
                'date' => $date->toDateString(),
                'rate_from' => $period['from']?->toDateString(),
                'rate_to' => $period['to']?->toDateString(),
            ] : []),
        ]);
    }

    /**
     * GET /api/v1/cross-border — Which country's VAT applies to a sale, who pays it and what the invoice needs.
     */
    public function crossBorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => 'required|string|max:50',
            'to' => 'required|string|max:50',
            'customer' => 'required|string|in:consumer,business',
            'supply' => 'required|string|in:'.implode(',', CrossBorderVat::SUPPLIES),
            'over_threshold' => 'nullable|string|in:true,false,True,False,1,0',
            'amount' => 'nullable|numeric|min:0|max:999999999',
        ]);

        $sides = [];

        foreach (['from', 'to'] as $side) {
            $sides[$side] = CrossBorderVat::findCountry($validated[$side]);

            if ($sides[$side] === false) {
                return response()->json(['error' => "Country not found: {$validated[$side]}. Use non-eu for a country outside the EU."], 404);
            }
        }

        $answer = CrossBorderVat::decide(
            $sides['from'],
            $sides['to'],
            $validated['customer'] === 'business',
            $validated['supply'],
            filter_var($validated['over_threshold'] ?? false, FILTER_VALIDATE_BOOL),
        );

        return response()->json(['data' => $answer->toArray(isset($validated['amount']) ? (float) $validated['amount'] : null)]);
    }

    /**
     * POST /api/v1/oss-return — The figures of a One Stop Shop return from a list of sales. Nothing is stored.
     */
    public function ossReturn(Request $request): JsonResponse
    {
        $answer = OssReturn::answer($request->json()->all());

        return is_string($answer) ? response()->json(['error' => $answer], 422) : response()->json(['data' => $answer]);
    }

    /**
     * POST /api/v1/validate — Validate a VAT number via VIES.
     */
    public function validateVat(Request $request, ViesValidationService $viesService): JsonResponse
    {
        $validated = $request->validate([
            'country_code' => 'required|string|size:2',
            'vat_number' => 'required|string|min:5|max:50',
        ]);

        $result = $viesService->validate(
            $validated['country_code'],
            $validated['vat_number'],
        );

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * GET /api/v1/openapi.json — OpenAPI 3.1 specification.
     */
    public function openapi(): JsonResponse
    {
        $baseUrl = rtrim(config('app.url'), '/');

        $spec = [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'EU VAT Info API',
                'version' => '1.0.0',
                'description' => 'Free, open EU VAT rate data, calculator, and VIES validation for all 27 EU member states. No authentication required.',
                'contact' => ['url' => $baseUrl],
                'license' => ['name' => 'MIT', 'url' => 'https://opensource.org/licenses/MIT'],
            ],
            'servers' => [
                ['url' => $baseUrl.'/api/v1', 'description' => 'Production'],
            ],
            'paths' => [
                '/countries' => [
                    'get' => [
                        'operationId' => 'listCountries',
                        'summary' => 'List all EU countries with VAT rates',
                        'tags' => ['Countries'],
                        'responses' => [
                            '200' => [
                                'description' => 'Array of EU countries with current VAT rates',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CountryListResponse']]],
                            ],
                        ],
                    ],
                ],
                '/countries/{slug}' => [
                    'get' => [
                        'operationId' => 'getCountry',
                        'summary' => 'Get a single country by slug or ISO code',
                        'tags' => ['Countries'],
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Country slug (germany), ISO alpha-2 (DE), or code'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Country with VAT rates',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CountryResponse']]],
                            ],
                            '404' => ['description' => 'Country not found'],
                        ],
                    ],
                ],
                '/countries/{slug}/categories' => [
                    'get' => [
                        'operationId' => 'getCountryCategories',
                        'summary' => 'Get one EU country\'s VAT rates by category of goods and services',
                        'tags' => ['Categories'],
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Country slug (germany) or ISO alpha-2 code (DE)'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'The categories with a rate of their own. Other goods and services usually have the standard rate.',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CountryCategoriesResponse']]],
                            ],
                            '404' => ['description' => 'Country not found, or outside the EU'],
                        ],
                    ],
                ],
                '/categories' => [
                    'get' => [
                        'operationId' => 'listCategories',
                        'summary' => 'List the categories of goods and services with listed VAT rates',
                        'tags' => ['Categories'],
                        'responses' => [
                            '200' => [
                                'description' => 'Categories with the range of rates across the EU',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CategoryListResponse']]],
                            ],
                        ],
                    ],
                ],
                '/categories/{slug}' => [
                    'get' => [
                        'operationId' => 'getCategory',
                        'summary' => 'Compare the VAT rates of one category of goods and services across the EU',
                        'tags' => ['Categories'],
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Category slug from /categories, such as food or books'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Each country\'s rates for the category',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CategoryResponse']]],
                            ],
                            '404' => ['description' => 'Category not found'],
                        ],
                    ],
                ],
                '/countries/{slug}/history' => [
                    'get' => [
                        'operationId' => 'getCountryHistory',
                        'summary' => 'List every recorded standard rate of a country with its dates',
                        'tags' => ['Countries'],
                        'parameters' => [
                            ['name' => 'slug', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Country slug (germany) or ISO alpha-2 (DE)'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Standard rate periods, newest first, with the confirmed changes ahead',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/HistoryResponse']]],
                            ],
                            '404' => ['description' => 'Country not found'],
                        ],
                    ],
                ],
                '/calculate' => [
                    'get' => [
                        'operationId' => 'calculateVat',
                        'summary' => 'Calculate VAT for an amount and country',
                        'tags' => ['Calculator'],
                        'parameters' => [
                            ['name' => 'amount', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'number'], 'description' => 'Monetary amount'],
                            ['name' => 'country', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Country slug, ISO code, or name'],
                            ['name' => 'rate_type', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'enum' => ['standard', 'reduced', 'super_reduced', 'parking'], 'default' => 'standard']],
                            ['name' => 'mode', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'enum' => ['add', 'remove'], 'default' => 'add'], 'description' => 'add = net→gross, remove = gross→net'],
                            ['name' => 'date', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Use the standard rate that applied on this day, up to 12 months ahead. Works with rate_type=standard only.'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Calculation result',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CalculationResponse']]],
                            ],
                            '404' => ['description' => 'Country not found'],
                            '422' => ['description' => 'A parameter is missing or not allowed, the country has no rate of that type, or no rate is recorded for the date'],
                        ],
                    ],
                ],
                '/cross-border' => [
                    'get' => [
                        'operationId' => 'getVatTreatment',
                        'summary' => 'Find which country\'s VAT applies to a sale and who pays it',
                        'tags' => ['Calculator'],
                        'parameters' => [
                            ['name' => 'from', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Seller\'s country: slug, ISO code or name, or non-eu for any country outside the EU'],
                            ['name' => 'to', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Customer\'s country, written the same way'],
                            ['name' => 'customer', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'enum' => ['consumer', 'business']]],
                            ['name' => 'supply', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'enum' => CrossBorderVat::SUPPLIES], 'description' => 'digital = telecom, broadcasting and electronic services'],
                            ['name' => 'over_threshold', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'boolean', 'default' => false], 'description' => 'Whether the seller sells more than EUR 10,000 a year (goods and digital services) to consumers in other EU countries'],
                            ['name' => 'amount', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'number'], 'description' => 'Net amount, to get the VAT at the standard rate'],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'The VAT treatment under the general rules, with the articles of the VAT Directive',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/CrossBorderResponse']]],
                            ],
                            '404' => ['description' => 'Country not found'],
                            '422' => ['description' => 'A parameter is missing or not allowed'],
                        ],
                    ],
                ],
                '/oss-return' => [
                    'post' => [
                        'operationId' => 'prepareOssReturn',
                        'summary' => 'Work out the figures of a One Stop Shop return from a list of sales',
                        'description' => 'Send the country, date and amount of each sale only, never names, addresses or order numbers. Nothing is stored.',
                        'tags' => ['Calculator'],
                        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => OssReturn::schema()]]],
                        'responses' => [
                            '200' => [
                                'description' => 'The taxable amount and VAT per country and rate',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/OssReturnResponse']]],
                            ],
                            '422' => ['description' => 'Something in the request is missing or not allowed; "error" says what'],
                        ],
                    ],
                ],
                '/validate' => [
                    'post' => [
                        'operationId' => 'validateVatNumber',
                        'summary' => 'Validate an EU VAT number via VIES',
                        'tags' => ['Validation'],
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['country_code', 'vat_number'],
                                        'properties' => [
                                            'country_code' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 2, 'description' => 'ISO country code (use EL for Greece)'],
                                            'vat_number' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 50, 'description' => 'VAT number without country prefix'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Validation result with company info if valid',
                                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationResponse']]],
                            ],
                            '422' => ['description' => 'Validation error'],
                        ],
                    ],
                ],
            ],
            'components' => [
                'schemas' => [
                    'Country' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string', 'example' => 'Germany'],
                            'iso_code' => ['type' => 'string', 'example' => 'DE'],
                            'slug' => ['type' => 'string', 'example' => 'germany'],
                            'currency' => ['type' => 'string', 'example' => 'EUR'],
                            'rates' => [
                                'type' => 'object',
                                'properties' => [
                                    'standard' => ['type' => 'number', 'example' => 19],
                                    'reduced' => ['type' => ['number', 'null'], 'example' => 7, 'description' => 'The lowest reduced rate'],
                                    'reduced_rates' => ['type' => 'array', 'items' => ['type' => 'number'], 'example' => [7], 'description' => 'Every reduced rate, lowest first'],
                                    'super_reduced' => ['type' => ['number', 'null']],
                                    'parking' => ['type' => ['number', 'null']],
                                ],
                            ],
                            'vat_number' => [
                                'type' => ['object', 'null'],
                                'description' => 'The shape of the country\'s VAT numbers in the Commission\'s notation (9 a digit, L a letter, X a letter or a digit); null outside the EU VAT system. VIES decides whether a number exists.',
                                'properties' => [
                                    'prefix' => ['type' => 'string', 'example' => 'DE'],
                                    'format' => ['type' => 'string', 'example' => 'DE999999999'],
                                    'masks' => ['type' => 'array', 'items' => ['type' => 'string'], 'example' => ['DE999999999']],
                                    'pattern' => ['type' => 'string', 'example' => '^DE\\d{9}$', 'description' => 'Regular expression for a number written without spaces or punctuation'],
                                ],
                            ],
                            'last_updated' => ['type' => 'string', 'format' => 'date-time', 'description' => 'When the country\'s entry last changed'],
                            'last_checked' => ['type' => ['string', 'null'], 'format' => 'date-time', 'description' => 'When the rates last matched the figures in the European Commission\'s Taxes in Europe Database, compared every week; null outside the EU and until the first check after a change'],
                        ],
                    ],
                    'CountryListResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Country']],
                        ],
                    ],
                    'CountryResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['$ref' => '#/components/schemas/Country'],
                        ],
                    ],
                    'CountryIdentity' => [
                        'type' => 'object',
                        'properties' => [
                            'country' => ['type' => 'string', 'example' => 'Germany'],
                            'iso_code' => ['type' => 'string', 'example' => 'DE'],
                            'slug' => ['type' => 'string', 'example' => 'germany'],
                            'standard_rate' => ['type' => 'number', 'example' => 19],
                        ],
                    ],
                    'CategoryRate' => [
                        'type' => 'object',
                        'properties' => [
                            'rate' => ['type' => 'number', 'example' => 7, 'description' => '0 means zero-rated or exempt; the notes say which where the country reports it'],
                            'notes' => [
                                'type' => 'array',
                                'description' => 'What the rate covers, in the words of the Commission\'s Taxes in Europe Database or, where it names no goods, of the national tax authority',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'heading' => ['type' => ['string', 'null'], 'description' => 'The heading of the VAT Directive when it is narrower than the category'],
                                        'note' => ['type' => ['string', 'null']],
                                        'source' => ['type' => 'string', 'format' => 'uri'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'CategoryListResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'slug' => ['type' => 'string', 'example' => 'food'],
                                        'name' => ['type' => 'string', 'example' => 'Food'],
                                        'countries' => ['type' => 'integer', 'description' => 'How many EU countries list a rate for it'],
                                        'lowest_rate' => ['type' => 'number'],
                                        'highest_rate' => ['type' => 'number'],
                                        'last_checked' => ['type' => 'string', 'format' => 'date-time'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'CategoryResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'slug' => ['type' => 'string', 'example' => 'food'],
                                    'name' => ['type' => 'string', 'example' => 'Food'],
                                    'countries' => [
                                        'type' => 'array',
                                        'description' => 'Lowest rate first',
                                        'items' => ['allOf' => [
                                            ['$ref' => '#/components/schemas/CountryIdentity'],
                                            ['type' => 'object', 'properties' => ['rates' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/CategoryRate']]]],
                                        ]],
                                    ],
                                    'not_listed' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/CountryIdentity'], 'description' => 'Countries without a listed rate for the category. The standard rate usually applies, unless the goods are exempt or listed under another category.'],
                                    'last_checked' => ['type' => 'string', 'format' => 'date-time'],
                                ],
                            ],
                        ],
                    ],
                    'CountryCategoriesResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => ['allOf' => [
                                ['$ref' => '#/components/schemas/CountryIdentity'],
                                [
                                    'type' => 'object',
                                    'properties' => [
                                        'categories' => [
                                            'type' => 'array',
                                            'items' => [
                                                'type' => 'object',
                                                'properties' => [
                                                    'slug' => ['type' => 'string', 'example' => 'food'],
                                                    'name' => ['type' => 'string', 'example' => 'Food'],
                                                    'rates' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/CategoryRate']],
                                                ],
                                            ],
                                        ],
                                        'last_checked' => ['type' => 'string', 'format' => 'date-time'],
                                    ],
                                ],
                            ]],
                        ],
                    ],
                    'HistoryResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'country' => ['type' => 'string'],
                                    'iso_code' => ['type' => 'string'],
                                    'rate_type' => ['type' => 'string', 'enum' => ['standard']],
                                    'periods' => [
                                        'type' => 'array',
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => [
                                                'rate' => ['type' => 'number', 'example' => 16],
                                                'from' => ['type' => ['string', 'null'], 'format' => 'date', 'example' => '2020-07-01', 'description' => 'First recorded day; null when not recorded'],
                                                'to' => ['type' => ['string', 'null'], 'format' => 'date', 'example' => '2020-12-31', 'description' => 'Last day; null when no end is set'],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'CalculationResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'country' => ['type' => 'string'],
                                    'iso_code' => ['type' => 'string'],
                                    'rate_type' => ['type' => 'string'],
                                    'rate' => ['type' => 'number'],
                                    'mode' => ['type' => 'string'],
                                    'amount' => ['type' => 'number'],
                                    'net' => ['type' => 'number'],
                                    'vat' => ['type' => 'number'],
                                    'gross' => ['type' => 'number'],
                                    'currency' => ['type' => 'string'],
                                    'date' => ['type' => 'string', 'format' => 'date', 'description' => 'Only when the request has a date'],
                                    'rate_from' => ['type' => ['string', 'null'], 'format' => 'date', 'description' => 'First recorded day of the rate; null when not recorded. Only when the request has a date'],
                                    'rate_to' => ['type' => ['string', 'null'], 'format' => 'date', 'description' => 'Last day of the rate; null when no end is set. Only when the request has a date'],
                                ],
                            ],
                        ],
                    ],
                    'CrossBorderResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'seller' => ['type' => 'string', 'example' => 'DE', 'description' => 'ISO code, or non-eu'],
                                    'customer' => ['type' => 'string', 'example' => 'ES', 'description' => 'ISO code, or non-eu'],
                                    'customer_type' => ['type' => 'string', 'enum' => ['consumer', 'business']],
                                    'supply' => ['type' => 'string', 'enum' => CrossBorderVat::SUPPLIES],
                                    'over_threshold' => ['type' => ['boolean', 'null'], 'description' => 'Null when the yearly limit does not matter'],
                                    'case' => ['type' => 'string', 'example' => 'consumer_over'],
                                    'outcome' => ['type' => 'string', 'enum' => CrossBorderVat::OUTCOMES, 'description' => 'charge: the seller charges VAT. customer: the customer declares it. none: no EU VAT. import: VAT is due on import.'],
                                    'seller_charges_vat' => ['type' => 'boolean'],
                                    'vat_country' => ['type' => ['object', 'null'], 'properties' => ['name' => ['type' => 'string'], 'iso_code' => ['type' => 'string']], 'description' => 'The country whose VAT applies, whoever pays it'],
                                    'standard_rate' => ['type' => ['number', 'null'], 'description' => 'Its standard rate; a reduced rate may apply to the goods or service'],
                                    'net' => ['type' => ['number', 'null']],
                                    'vat' => ['type' => ['number', 'null']],
                                    'gross' => ['type' => ['number', 'null']],
                                    'reason' => ['type' => 'string'],
                                    'exceptions' => ['type' => ['string', 'null']],
                                    'limits' => ['type' => 'string'],
                                    'invoice_wording' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'What the invoice must mention when it has no VAT'],
                                    'one_stop_shop' => ['type' => ['string', 'null'], 'enum' => ['union', 'non_union', 'import', null]],
                                    'articles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Articles of the VAT Directive (2006/112/EC)'],
                                    'sources' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uri']],
                                ],
                            ],
                        ],
                    ],
                    'OssReturnResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'quarter' => ['type' => 'object', 'properties' => ['id' => ['type' => 'string', 'example' => '2026-Q4'], 'from' => ['type' => 'string', 'format' => 'date'], 'to' => ['type' => 'string', 'format' => 'date'], 'due' => ['type' => 'string', 'format' => 'date', 'description' => 'Last day to file the return and pay']]],
                                    'currency' => ['type' => 'string', 'example' => 'EUR'],
                                    'rows' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                                        'country' => ['type' => 'object', 'properties' => ['iso_code' => ['type' => 'string'], 'name' => ['type' => 'string']]],
                                        'rate_type' => ['type' => 'string', 'enum' => ['standard', 'reduced']],
                                        'rate' => ['type' => 'number'],
                                        'sales' => ['type' => 'integer', 'description' => 'How many sales the row adds up'],
                                        'taxable_amount' => ['type' => 'number'],
                                        'vat' => ['type' => 'number'],
                                    ]]],
                                    'taxable_amount' => ['type' => 'number'],
                                    'vat' => ['type' => 'number'],
                                    'left_out' => ['type' => 'array', 'description' => 'Sales that are not in the figures, by their place in the list, counted from 1', 'items' => ['type' => 'object', 'properties' => [
                                        'reason' => ['type' => 'string', 'enum' => OssReturn::REASONS],
                                        'meaning' => ['type' => 'string'],
                                        'sales' => ['type' => 'array', 'items' => ['type' => 'integer']],
                                    ]]],
                                    'limits' => ['type' => 'string'],
                                    'sources' => ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'uri']],
                                ],
                            ],
                        ],
                    ],
                    'ValidationResponse' => [
                        'type' => 'object',
                        'properties' => [
                            'data' => [
                                'type' => 'object',
                                'properties' => [
                                    'valid' => ['type' => 'boolean', 'description' => 'Also false when the number could not be checked: read error_code first.'],
                                    'country_code' => ['type' => 'string'],
                                    'vat_number' => ['type' => 'string'],
                                    'name' => ['type' => ['string', 'null']],
                                    'address' => ['type' => ['string', 'null']],
                                    'source' => ['type' => 'string', 'enum' => ['vies_api', 'cache', 'database', 'database_fallback', 'error']],
                                    'error' => ['type' => 'string', 'description' => 'Only when the number could not be checked'],
                                    'error_code' => ['type' => 'string', 'description' => 'Only when the number could not be checked. INVALID_INPUT and codes that start with VOW-ERR mean VIES rejected the format; any other code, such as MS_UNAVAILABLE, means VIES or the member state did not answer.'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        return response()->json($spec)
            ->header('Cache-Control', 'public, max-age=3600');
    }

    private function formatCountry(Country $c): array
    {
        return [
            'name' => $c->name,
            'iso_code' => $c->iso_code,
            'code' => $c->iso_code,
            'slug' => $c->slug,
            'currency' => $c->currencyCode(),
            'rates' => $c->apiRates(),
            'vat_number' => VatNumberFormat::forCountry($c),
            'last_updated' => $c->updated_at?->toIso8601String(),
            'last_checked' => Country::ratesCheckedAt([$c])?->toIso8601String(),
        ];
    }
}
