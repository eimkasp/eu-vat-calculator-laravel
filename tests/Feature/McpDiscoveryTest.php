<?php

use App\Support\Mcp\VatMcpServer;

const CARD_PATH = '/api/mcp/server-card';
const CATALOG_PATH = '/.well-known/ai-catalog.json';

it('serves the server card at the endpoint followed by /server-card', function () {
    $response = $this->get(CARD_PATH, ['Accept' => VatMcpServer::CARD_MEDIA_TYPE])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/mcp-server-card+json');

    expect($response->json())->toBe(VatMcpServer::card())
        ->and($response->json('$schema'))->toBe('https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json')
        ->and($response->json('name'))->toBe('info.eu-vat/eu-vat-info')->toMatch('#^[a-zA-Z0-9.-]+/[a-zA-Z0-9._-]+$#')
        ->and($response->json('version'))->toBe(VatMcpServer::VERSION)
        ->and(mb_strlen($response->json('description')))->toBeGreaterThan(0)->toBeLessThanOrEqual(100)
        ->and(mb_strlen($response->json('title')))->toBeLessThanOrEqual(100)
        ->and($response->json('remotes'))->toBe([[
            'type' => 'streamable-http',
            'url' => 'https://eu-vat.info/api/mcp',
            'supportedProtocolVersions' => VatMcpServer::PROTOCOL_VERSIONS,
        ]])
        ->and(VatMcpServer::cardUrl())->toBe('https://eu-vat.info'.CARD_PATH)
        // What the server can do is asked for at runtime, never declared in the card.
        ->and($response->json())->not->toHaveKeys(['tools', 'capabilities', 'instructions']);
});

it('points from the AI catalog to the server card', function () {
    $response = $this->get(CATALOG_PATH)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/ai-catalog+json')
        ->assertCookieMissing(config('session.cookie'));

    expect($response->json())->toBe([
        'specVersion' => '0.9',
        'entries' => [[
            'identifier' => 'urn:air:eu-vat.info:eu-vat-info:mcp',
            'type' => 'application/mcp-server-card+json',
            'url' => 'https://eu-vat.info'.CARD_PATH,
        ]],
    ]);
});

it('lets browsers read, cache and revalidate the discovery documents', function (string $path) {
    $response = $this->get($path, ['Origin' => 'https://client.example'])
        ->assertOk()
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertHeader('Access-Control-Allow-Methods', 'GET')
        ->assertHeader('Access-Control-Allow-Headers', 'Content-Type, If-None-Match')
        ->assertHeader('Access-Control-Expose-Headers', 'ETag');

    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=3600')
        ->and($etag = $response->headers->get('ETag'))->not->toBeEmpty();

    $this->get($path, ['If-None-Match' => $etag])
        ->assertStatus(304)
        ->assertHeader('ETag', $etag)
        ->assertHeader('Access-Control-Allow-Origin', '*');

    $preflight = $this->call('OPTIONS', $path, server: [
        'HTTP_ORIGIN' => 'https://client.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'if-none-match',
    ])->assertNoContent()->assertHeader('Access-Control-Allow-Origin', '*');

    expect(strtolower($preflight->headers->get('Access-Control-Allow-Headers')))->toContain('if-none-match');
})->with([CARD_PATH, CATALOG_PATH]);

it('advertises the discovery documents in the homepage Link header', function () {
    $links = implode(', ', $this->get('/')->assertOk()->headers->all('link'));

    expect($links)
        ->toContain('</.well-known/api-catalog>; rel="api-catalog"')
        ->toContain('</api/v1/openapi.json>; rel="service-desc"')
        ->toContain('</llms.txt>; rel="service-doc"')
        ->toContain('</.well-known/ai-catalog.json>; rel="ai-catalog"; type="application/ai-catalog+json"')
        ->toContain('</api/mcp/server-card>; rel="service-meta"; type="application/mcp-server-card+json"')
        ->toContain('</sitemap.xml>; rel="describedby"')
        ->not->toContain('server-card.json');
});

it('sends every other pointer to the current server card', function () {
    $card = VatMcpServer::cardUrl();

    expect(collect($this->getJson('/.well-known/api-catalog')->json('linkset'))->firstWhere('anchor', VatMcpServer::endpoint())['service-meta'])
        ->toBe([['href' => $card, 'type' => 'application/mcp-server-card+json']])
        ->and($this->getJson('/.well-known/oauth-protected-resource')->json('mcp.server_card'))->toBe($card);

    $this->get('/llms.txt')->assertOk()
        ->assertSee(CARD_PATH)
        ->assertSee(CATALOG_PATH)
        ->assertDontSee('server-card.json');

    $this->get('/mcp-server')->assertOk()
        ->assertSee('href="'.CARD_PATH.'"', false)
        ->assertDontSee('server-card.json');
});
