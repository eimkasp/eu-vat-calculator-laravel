<?php

use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;

afterEach(function () {
    SupportDisablingBackButtonCache::$disableBackButtonCache = false;
});

// ── Web Bot Auth: /.well-known/http-message-signatures-directory ────────────

it('returns a JWKS with at least one key when keys are generated', function () {
    $this->artisan('bot-auth:generate-keys', ['--force' => true]);

    $response = $this->getJson('/.well-known/http-message-signatures-directory');

    expect($response->headers->get('Cache-Control'))->toContain('max-age=86400');

    $keys = $response->json('keys');
    expect($keys)->toHaveCount(1);
    expect($keys[0])->toHaveKeys(['kty', 'crv', 'x', 'y', 'kid', 'use', 'alg'])
        ->not->toHaveKey('d'); // the private key
    expect($keys[0]['kty'])->toBe('EC');
    expect($keys[0]['crv'])->toBe('P-256');
    expect($keys[0]['alg'])->toBe('ES256');
});

it('returns empty JWKS when no keys have been generated', function () {
    Storage::disk('local')->delete('bot-auth/public-key.json');

    $response = $this->getJson('/.well-known/http-message-signatures-directory');

    $response->assertSuccessful();
    expect($response->json('keys'))->toBeEmpty();
});

// ── JWKS endpoint shares the same keys ──────────────────────────────────────

it('serves JWKS at /.well-known/jwks.json with the same keys', function () {
    $this->artisan('bot-auth:generate-keys', ['--force' => true]);

    $sigDir = $this->getJson('/.well-known/http-message-signatures-directory')->json();
    $jwks = $this->getJson('/.well-known/jwks.json')->json();

    expect($jwks)->toEqual($sigDir);
});

// ── OAuth Protected Resource Metadata: /.well-known/oauth-protected-resource

it('serves OAuth Protected Resource Metadata per RFC 9728', function () {
    $response = $this->getJson('/.well-known/oauth-protected-resource')
        ->assertSuccessful()
        ->assertJsonStructure(['resource', 'scopes_supported', 'bearer_methods_supported', 'resource_documentation'])
        ->assertJsonPath('authorization_servers', [config('app.url')])
        ->assertJsonPath('jwks_uri', config('app.url').'/.well-known/jwks.json')
        ->assertJsonPath('mcp.transport', 'streamable-http')
        ->assertJsonPath('x402.protocol', 'https://x402.org');

    expect($response->json('resource_signing_alg_values_supported'))->toContain('ES256')
        ->and($response->json('mcp.endpoint'))->toEndWith('/api/mcp')
        ->and($response->json('x402.discovery'))->toContain('/api/x402/info');
});

// ── Key generation command ──────────────────────────────────────────────────

it('generates bot auth keys via artisan command', function () {
    Storage::disk('local')->delete('bot-auth/public-key.json');
    Storage::disk('local')->delete('bot-auth/private-key.pem');
    Storage::disk('local')->delete('bot-auth/private-key.json');

    $this->artisan('bot-auth:generate-keys')
        ->expectsOutput('Bot auth keys generated successfully.')
        ->assertSuccessful();

    expect(Storage::disk('local')->exists('bot-auth/public-key.json'))->toBeTrue();
    expect(Storage::disk('local')->exists('bot-auth/private-key.pem'))->toBeTrue();
    expect(Storage::disk('local')->exists('bot-auth/private-key.json'))->toBeTrue();
});

it('does not overwrite existing keys without --force', function () {
    $this->artisan('bot-auth:generate-keys', ['--force' => true]);

    $original = Storage::disk('local')->get('bot-auth/public-key.json');

    $this->artisan('bot-auth:generate-keys')
        ->expectsOutput('Bot auth keys already exist. Use --force to regenerate.')
        ->assertSuccessful();

    expect(Storage::disk('local')->get('bot-auth/public-key.json'))->toBe($original);
});

it('overwrites keys when --force is used', function () {
    $this->artisan('bot-auth:generate-keys', ['--force' => true]);
    $original = Storage::disk('local')->get('bot-auth/public-key.json');

    $this->artisan('bot-auth:generate-keys', ['--force' => true]);
    $regenerated = Storage::disk('local')->get('bot-auth/public-key.json');

    // Keys should be different (new random key pair)
    expect($regenerated)->not->toBe($original);
});

it('stores private key with d parameter in private-key.json', function () {
    $this->artisan('bot-auth:generate-keys', ['--force' => true]);

    $privateJwk = json_decode(Storage::disk('local')->get('bot-auth/private-key.json'), true);

    expect($privateJwk)->toHaveKeys(['kty', 'crv', 'x', 'y', 'd', 'kid', 'alg']);
    expect($privateJwk['d'])->not->toBeEmpty();
});

// ── API Catalog includes x402 discovery ─────────────────────────────────────

it('includes x402 entry in api-catalog linkset', function () {
    $response = $this->getJson('/.well-known/api-catalog');

    $response->assertSuccessful();
    $response->assertHeader('Content-Type', 'application/linkset+json');

    $linkset = $response->json('linkset');
    expect($linkset)->toHaveCount(6);

    $x402Entry = collect($linkset)->first(fn (array $entry) => str_contains($entry['anchor'], '/api/x402/info'));
    expect($x402Entry)->not->toBeNull();
    expect($x402Entry['service-desc'][0]['href'])->toBe('https://x402.org');
    expect($x402Entry)->toHaveKey('describes');
});

// ── OAuth Protected Resource includes x402 ──────────────────────────────────

// ── ACP Discovery Document ──────────────────────────────────────────────────

it('serves ACP discovery document at /.well-known/acp.json', function () {
    SupportDisablingBackButtonCache::$disableBackButtonCache = true;

    $response = $this->getJson('/.well-known/acp.json');

    $response->assertSuccessful()
        ->assertJsonStructure([
            'protocol' => ['name', 'version', 'supported_versions', 'documentation_url'],
            'api_base_url',
            'transports',
            'capabilities' => ['services'],
        ])
        ->assertJsonPath('protocol.name', 'acp');

    expect($response->headers->get('Cache-Control'))->toContain('public')
        ->toContain('max-age=3600');

    expect($response->json('transports'))->toBeArray()->not->toBeEmpty();
    expect($response->json('capabilities.services'))->toBeArray()->not->toBeEmpty();
    expect($response->json('api_base_url'))->toStartWith('http');
});
