<?php

use App\Models\Country;
use App\Models\VatRateChange;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── GET /api/x402/info (free, no payment required) ──────────────────────────

it('describes the protocol, the wallet and every paid endpoint in the x402 info', function () {
    config(['x402.wallet_address' => '0xTestWallet123']);

    $response = $this->getJson('/api/x402/info')
        ->assertSuccessful()
        ->assertJsonPath('protocol', 'x402')
        ->assertJsonPath('version', 2)
        ->assertJsonPath('payTo', '0xTestWallet123')
        ->assertJsonPath('asset', 'USDC')
        ->assertJsonStructure(['enabled', 'docs', 'description', 'network', 'facilitator', 'free_endpoints', 'donate_page'])
        ->assertJsonCount(3, 'endpoints');

    foreach ($response->json('endpoints') as $endpoint) {
        expect($endpoint)->toHaveKeys(['route', 'url', 'price', 'description', 'mime_type'])
            ->and($endpoint['url'])->toContain('/api/x402/');
    }
});

// ── x402 middleware disabled (default) ──────────────────────────────────────

it('serves donate endpoint without payment when x402 is disabled', function () {
    config(['x402.enabled' => false]);

    $this->getJson('/api/x402/donate')
        ->assertSuccessful()
        ->assertJsonPath('project', 'EU VAT Info');
});

it('serves premium vat-rates without payment when x402 is disabled', function () {
    config(['x402.enabled' => false]);

    Country::factory(3)->create();

    $this->getJson('/api/x402/premium/vat-rates')
        ->assertSuccessful()
        ->assertJsonStructure([
            'meta' => ['total_countries', 'last_updated', 'source', 'update_frequency'],
            'countries',
            'recent_changes',
        ]);
});

// ── x402 middleware enabled — returns 402 without payment ───────────────────

it('asks for payment on the premium endpoints when x402 is enabled', function (string $path) {
    config([
        'x402.enabled' => true,
        'x402.wallet_address' => '0xTestWalletAddress',
    ]);

    Country::factory()->create(['slug' => 'germany']);

    $this->getJson($path)
        ->assertStatus(402)
        ->assertHeader('PAYMENT-REQUIRED');
})->with(['/api/x402/premium/vat-rates', '/api/x402/premium/country/germany']);

// ── x402 does not affect free API routes ────────────────────────────────────

it('does not affect free API routes when x402 is enabled', function () {
    config([
        'x402.enabled' => true,
        'x402.wallet_address' => '0xTestWalletAddress',
    ]);

    Country::factory(2)->create();

    $this->getJson('/api/countries')
        ->assertSuccessful();
});

// ── PAYMENT-REQUIRED header is valid base64 JSON ────────────────────────────

// ── Premium endpoints return enriched data ──────────────────────────────────

it('returns enriched data from premium vat-rates endpoint', function () {
    config(['x402.enabled' => false]);

    $country = Country::factory()->create(['name' => 'Germany', 'slug' => 'germany']);
    VatRateChange::factory()->create(['country_id' => $country->id]);

    $response = $this->getJson('/api/x402/premium/vat-rates');

    $response->assertSuccessful();
    expect($response->json('meta.total_countries'))->toBe(1);
    expect($response->json('countries'))->toHaveCount(1);
    expect($response->json('recent_changes'))->toHaveCount(1);
});

it('returns full country data from premium country endpoint', function () {
    config(['x402.enabled' => false]);

    $country = Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'standard_rate' => 19,
    ]);

    $response = $this->getJson('/api/x402/premium/country/germany');

    $response->assertSuccessful();
    expect($response->json('country.name'))->toBe('Germany');
    expect($response->json('country.slug'))->toBe('germany');
    expect($response->json('rates.standard'))->toBe(19);
    expect($response->json('rate_history'))->toBeArray();
    expect($response->json('meta'))->toHaveKeys(['updated_at', 'source', 'api_url', 'web_url']);
});

// ── GET /api root discovery endpoint ────────────────────────────────────────

it('returns API discovery index from /api root', function () {
    $this->getJson('/api')
        ->assertSuccessful()
        ->assertJsonPath('name', 'EU VAT Info API')
        ->assertJsonPath('x402.version', 2)
        ->assertJsonPath('x402.protocol', 'https://x402.org')
        ->assertJsonCount(3, 'x402.endpoints')
        ->assertJsonStructure([
            'name',
            'description',
            'documentation',
            'api_catalog',
            'endpoints',
            'x402' => ['info', 'protocol', 'version', 'network', 'enabled', 'endpoints'],
        ]);
});

// ── x402 info endpoint includes full discovery fields ───────────────────────

// ── 402 response includes CORS expose headers ───────────────────────────────

it('asks for the exact payment in the body and in a header browsers may read', function () {
    config([
        'x402.enabled' => true,
        'x402.wallet_address' => '0xTestWalletAddress',
        'x402.network' => 'eip155:84532',
    ]);

    $response = $this->getJson('/api/x402/donate');

    $response->assertJsonPath('error', 'Payment Required');
    expect($response->json('x402.x402Version'))->toBe(2)
        ->and($response->json('x402.accepts'))->toHaveCount(1)
        ->and($response->json('x402.accepts.0'))->toMatchArray([
            'scheme' => 'exact',
            'payTo' => '0xTestWalletAddress',
            'network' => 'eip155:84532',
            'asset' => 'USDC',
            // $0.10 in atomic units: USDC has 6 decimals
            'maxAmountRequired' => '100000',
        ])
        ->and(json_decode(base64_decode($response->headers->get('PAYMENT-REQUIRED')), true))->toBe($response->json('x402'));

    $response->assertStatus(402);
    $response->assertHeader('Access-Control-Expose-Headers', 'PAYMENT-REQUIRED, PAYMENT-RESPONSE');
});
