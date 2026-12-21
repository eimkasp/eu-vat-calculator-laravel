<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Services\ViesValidationService;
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
                'country_history' => $baseUrl.'/api/v1/countries/{slug}/history',
                'calculate' => $baseUrl.'/api/v1/calculate',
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
                            '422' => ['description' => 'Rate type unavailable for country, or no rate recorded for the date'],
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
                            'last_updated' => ['type' => 'string', 'format' => 'date-time'],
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
                                    'valid' => ['type' => 'boolean'],
                                    'country_code' => ['type' => 'string'],
                                    'vat_number' => ['type' => 'string'],
                                    'company_name' => ['type' => ['string', 'null']],
                                    'company_address' => ['type' => ['string', 'null']],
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
        ];
    }
}
