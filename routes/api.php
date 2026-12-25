<?php

use App\Http\Controllers\Api\CountryRatesController;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\V1Controller;
use App\Http\Controllers\Api\VatValidationController;
use App\Http\Controllers\Api\X402Controller;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\WellKnownController;
use App\Http\Middleware\X402PaymentMiddleware;
use App\Models\Country;
use App\Models\VatRateChange;
use Illuminate\Support\Facades\Route;

// API root — discovery index for all available endpoints
Route::get('/', function () {
    $baseUrl = rtrim(config('app.url'), '/');

    return response()->json([
        'name' => 'EU VAT Info API',
        'description' => 'Free, open-source EU VAT data for developers, businesses, and AI agents.',
        'documentation' => $baseUrl.'/api/v1/openapi.json',
        'api_catalog' => $baseUrl.'/.well-known/api-catalog',
        'versions' => [
            'v1' => $baseUrl.'/api/v1',
        ],
        'endpoints' => [
            'countries' => $baseUrl.'/api/countries',
            'country' => $baseUrl.'/api/countries/{slug}',
            'llm_vat_rates' => $baseUrl.'/api/llm/vat-rates',
            'vat_changes' => $baseUrl.'/api/vat-changes',
            'vat_validate' => $baseUrl.'/api/vat/validation/validate',
            'vat_batch' => $baseUrl.'/api/vat/validation/batch',
            'health' => $baseUrl.'/api/vat/validation/health',
            'mcp' => $baseUrl.'/api/mcp',
        ],
        'x402' => [
            'info' => $baseUrl.'/api/x402/info',
            'discovery' => $baseUrl.'/api/x402/discovery/resources',
            'facilitator' => $baseUrl.'/api/x402',
            'protocol' => 'https://x402.org',
            'version' => 2,
            'network' => config('x402.network'),
            'enabled' => (bool) config('x402.enabled', false),
            'endpoints' => collect(config('x402.routes', []))->map(fn ($cfg, $route) => [
                'route' => $route,
                'url' => $baseUrl.'/'.ltrim(explode(' ', $route, 2)[1] ?? '', '/'),
                'price' => $cfg['price'],
                'description' => $cfg['description'],
            ])->values(),
        ],
    ]);
})->name('api.index');

// VAT Validation API
Route::prefix('vat/validation')->group(function () {
    Route::post('/validate', [VatValidationController::class, 'validate'])->middleware('throttle:vies')->name('api.vat.validate');
    Route::post('/batch', [VatValidationController::class, 'batchValidate'])->middleware('throttle:vies')->name('api.vat.batch');
    Route::get('/health', [VatValidationController::class, 'health'])->name('api.vat.health');
});

// add api route for country controller
Route::get('/vat/countries', [CountryController::class, 'index']);

Route::get('/countries', [CountryRatesController::class, 'index'])->name('api.countries.index');
Route::get('/countries/{slug}', [CountryRatesController::class, 'show'])->name('api.countries.show');

// LLM Context API
Route::get('/llm/vat-rates', function () {
    return Country::all()->map(function ($c) {
        return [
            'country' => $c->name,
            'iso' => $c->iso_code,
            'rates' => $c->apiRates(),
            'last_updated' => $c->updated_at->toIso8601String(),
        ];
    });
})->name('api.llm.vat-rates');

// VAT Rate Changes API
Route::get('/vat-changes', function () {
    return VatRateChange::with('country:id,name,iso_code,slug')
        ->orderByDesc('change_date')
        ->limit(100)
        ->get()
        ->map(function ($change) {
            return [
                'id' => $change->id,
                'country' => [
                    'name' => $change->country->name ?? '',
                    'code' => $change->country->iso_code ?? '',
                    'slug' => $change->country->slug ?? '',
                ],
                'rate_type' => $change->rate_type,
                'applies_to' => $change->categoryLabel('en'),
                'old_rate' => (float) $change->old_rate,
                'new_rate' => (float) $change->new_rate,
                'change_date' => $change->change_date?->toDateString(),
                'change_direction' => $change->change_direction,
                'change_reason' => $change->change_reason,
                'description' => $change->description,
            ];
        });
})->name('api.vat-changes');

// API v1 — versioned, documented endpoints
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/', [V1Controller::class, 'index'])->name('index');
    Route::get('/countries', [V1Controller::class, 'countries'])->name('countries');
    Route::get('/countries/{slug}', [V1Controller::class, 'country'])->name('country');
    Route::get('/countries/{slug}/categories', [V1Controller::class, 'countryCategories'])->name('country-categories');
    Route::get('/categories', [V1Controller::class, 'categories'])->name('categories');
    Route::get('/categories/{slug}', [V1Controller::class, 'category'])->name('category');
    Route::get('/countries/{slug}/history', [V1Controller::class, 'history'])->name('country.history');
    Route::get('/calculate', [V1Controller::class, 'calculate'])->name('calculate');
    Route::get('/cross-border', [V1Controller::class, 'crossBorder'])->name('cross-border');
    Route::post('/oss-return', [V1Controller::class, 'ossReturn'])->name('oss-return');
    Route::post('/validate', [V1Controller::class, 'validateVat'])->middleware('throttle:vies')->name('validate');
    Route::get('/openapi.json', [V1Controller::class, 'openapi'])->name('openapi');
});

// MCP Server (Model Context Protocol) — read-only, no auth
Route::post('/mcp', [McpController::class, 'handle'])
    ->withoutMiddleware('throttle:api')
    ->middleware('throttle:mcp')
    ->name('api.mcp');

// MCP Server Card (SEP-2127), at the endpoint followed by /server-card
Route::get('/mcp/server-card', [WellKnownController::class, 'mcpServerCard'])->name('api.mcp.server-card');

// x402 Payment Protocol — info endpoint (free, describes paid routes)
Route::get('/x402/info', [X402Controller::class, 'info'])->name('api.x402.info');

// x402 Bazaar-compatible resource discovery
Route::get('/x402/discovery/resources', [X402Controller::class, 'discoveryResources'])->name('api.x402.discovery');

// x402 Payment Protocol — paid endpoints (require x402 payment when enabled)
Route::middleware(X402PaymentMiddleware::class)->group(function () {
    Route::get('/x402/donate', [X402Controller::class, 'donate'])->name('api.x402.donate');
    Route::get('/x402/premium/vat-rates', [X402Controller::class, 'premiumVatRates'])->name('api.x402.premium.vat-rates');
    Route::get('/x402/premium/country/{slug}', [X402Controller::class, 'premiumCountry'])->name('api.x402.premium.country');
});
