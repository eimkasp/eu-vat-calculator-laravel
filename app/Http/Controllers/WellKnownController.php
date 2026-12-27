<?php

namespace App\Http\Controllers;

use App\Support\Mcp\VatMcpServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class WellKnownController extends Controller
{
    /**
     * RFC 9727 — API Catalog (application/linkset+json per RFC 9264).
     */
    public function apiCatalog(): JsonResponse
    {
        $baseUrl = config('app.url');

        $linkset = [
            'linkset' => [
                [
                    'anchor' => $baseUrl.'/api/v1',
                    'service-desc' => [['href' => $baseUrl.'/api/v1/openapi.json', 'type' => 'application/vnd.oai.openapi+json']],
                    'service-doc' => [['href' => $baseUrl.'/vat-validation-api', 'type' => 'text/html'], ['href' => $baseUrl.'/llms.txt', 'type' => 'text/plain']],
                    'status' => [['href' => $baseUrl.'/up']],
                ],
                [
                    'anchor' => VatMcpServer::endpoint(),
                    'service-meta' => [['href' => VatMcpServer::cardUrl(), 'type' => VatMcpServer::CARD_MEDIA_TYPE]],
                    'service-doc' => [['href' => $baseUrl.'/mcp-server', 'type' => 'text/html']],
                    'status' => [['href' => $baseUrl.'/up']],
                ],
                [
                    'anchor' => $baseUrl.'/api/countries',
                    'service-doc' => [['href' => $baseUrl.'/llms.txt', 'type' => 'text/plain']],
                    'status' => [['href' => $baseUrl.'/up']],
                ],
                [
                    'anchor' => $baseUrl.'/api/vat/validation',
                    'service-doc' => [['href' => $baseUrl.'/vat-validation-api', 'type' => 'text/html']],
                    'status' => [['href' => $baseUrl.'/api/vat/validation/health']],
                ],
                [
                    'anchor' => $baseUrl.'/api/llm/vat-rates',
                    'service-doc' => [['href' => $baseUrl.'/llms.txt', 'type' => 'text/plain']],
                    'status' => [['href' => $baseUrl.'/up']],
                ],
                // x402 Payment Protocol — paid endpoints
                [
                    'anchor' => $baseUrl.'/api/x402/info',
                    'service-desc' => [['href' => 'https://x402.org', 'type' => 'text/html']],
                    'service-doc' => [['href' => $baseUrl.'/donate', 'type' => 'text/html']],
                    'status' => [['href' => $baseUrl.'/up']],
                    'describes' => collect(config('x402.routes', []))->map(fn ($cfg, $route) => [
                        'href' => $baseUrl.'/'.ltrim(explode(' ', $route, 2)[1] ?? '', '/'),
                        'type' => $cfg['mime_type'] ?? 'application/json',
                    ])->values()->all(),
                ],
            ],
        ];

        return response()->json($linkset)
            ->header('Content-Type', 'application/linkset+json');
    }

    /**
     * RFC 8414 — OAuth 2.0 Authorization Server Metadata.
     * All endpoints are public; grant_types_supported: [] signals no OAuth flow is needed.
     */
    public function oauthAuthorizationServer(): JsonResponse
    {
        $baseUrl = config('app.url');

        return response()->json([
            'issuer' => $baseUrl,
            'grant_types_supported' => [],
            'response_types_supported' => [],
            'token_endpoint_auth_methods_supported' => ['none'],
            'jwks_uri' => $baseUrl.'/.well-known/jwks.json',
            'service_documentation' => $baseUrl.'/llms.txt',
            'ui_locales_supported' => ['en'],
            'op_policy_uri' => $baseUrl.'/privacy',
        ]);
    }

    /**
     * RFC 7517 — JSON Web Key Set.
     * Returns bot auth public key if generated, otherwise empty set.
     */
    public function jwks(): JsonResponse
    {
        $jwks = $this->loadBotAuthJwks();

        return response()->json($jwks);
    }

    /**
     * Web Bot Auth — HTTP Message Signatures Directory.
     * IETF WebBotAuth WG: https://datatracker.ietf.org/wg/webbotauth/about/
     *
     * Publishes a JWKS so receiving sites can verify signed requests from this bot/agent.
     */
    public function httpMessageSignaturesDirectory(): JsonResponse
    {
        $jwks = $this->loadBotAuthJwks();

        return response()->json($jwks)
            ->header('Cache-Control', 'public, max-age=86400');
    }

    /**
     * Load the bot auth JWKS from storage.
     */
    private function loadBotAuthJwks(): array
    {
        if (Storage::disk('local')->exists('bot-auth/public-key.json')) {
            return json_decode(Storage::disk('local')->get('bot-auth/public-key.json'), true) ?? ['keys' => []];
        }

        return ['keys' => []];
    }

    /**
     * Agent Skills Discovery Index — RFC v0.2.0.
     *
     * @see https://github.com/cloudflare/agent-skills-discovery-rfc
     */
    public function agentSkillsIndex(): JsonResponse
    {
        $skills = [
            [
                'name' => 'vat-rates',
                'type' => 'skill-md',
                'description' => 'Query live VAT rates (standard, reduced, super-reduced, parking) for the 27 EU member states and five other European countries. Calculate VAT, compare rates and list rate changes.',
                'url' => '/.well-known/agent-skills/vat-rates/SKILL.md',
                'digest' => 'sha256:'.hash_file('sha256', public_path('.well-known/agent-skills/vat-rates/SKILL.md')),
            ],
            [
                'name' => 'vies-validation',
                'type' => 'skill-md',
                'description' => 'Validate EU VAT numbers against the official VIES database. Single and batch validation with company name and address lookup.',
                'url' => '/.well-known/agent-skills/vies-validation/SKILL.md',
                'digest' => 'sha256:'.hash_file('sha256', public_path('.well-known/agent-skills/vies-validation/SKILL.md')),
            ],
        ];

        return response()->json([
            '$schema' => 'https://schemas.agentskills.io/discovery/0.2.0/schema.json',
            'skills' => $skills,
        ])->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * Agent skill files served as text/markdown for AI agent discovery.
     * Files live in public/.well-known/agent-skills/{skill}/SKILL.md
     */
    public function agentSkill(string $skill): Response
    {
        $allowed = ['vat-rates', 'vies-validation'];

        if (! in_array($skill, $allowed, true)) {
            abort(404);
        }

        $path = public_path(".well-known/agent-skills/{$skill}/SKILL.md");

        if (! file_exists($path)) {
            abort(404);
        }

        return response(file_get_contents($path))
            ->header('Content-Type', 'text/plain; charset=utf-8');
    }

    /**
     * RFC 9728 — OAuth Protected Resource Metadata.
     * Declares this site as a public resource requiring no authentication.
     * Includes MCP server metadata for AI agent discovery.
     */
    public function oauthProtectedResource(): JsonResponse
    {
        $baseUrl = config('app.url');

        return response()->json([
            'resource' => $baseUrl,
            'authorization_servers' => [$baseUrl],
            'scopes_supported' => [],
            'bearer_methods_supported' => [],
            'resource_signing_alg_values_supported' => ['ES256'],
            'resource_documentation' => $baseUrl.'/llms.txt',
            'resource_policy_uri' => $baseUrl.'/privacy',
            'jwks_uri' => $baseUrl.'/.well-known/jwks.json',

            // Agent skill discovery — Markdown files describing how to use each capability
            'agent_skills' => [
                $baseUrl.'/.well-known/agent-skills/vat-rates/SKILL.md',
                $baseUrl.'/.well-known/agent-skills/vies-validation/SKILL.md',
            ],

            // MCP (Model Context Protocol) server — freely accessible, no auth required
            'mcp' => [
                'endpoint' => VatMcpServer::endpoint(),
                'transport' => 'streamable-http',
                'protocol_version' => VatMcpServer::latestProtocolVersion(),
                'protocol_versions' => VatMcpServer::PROTOCOL_VERSIONS,
                'server_name' => VatMcpServer::NAME,
                'server_version' => VatMcpServer::VERSION,
                'description' => VatMcpServer::description(),
                'documentation' => $baseUrl.'/mcp-server',
                'server_card' => VatMcpServer::cardUrl(),
                'tools' => VatMcpServer::toolNames(),
                'clients' => ['Claude', 'Claude Code', 'ChatGPT', 'VS Code', 'Cursor', 'any client that supports remote MCP servers'],
            ],

            // x402 Payment Protocol — agent-native HTTP payments
            'x402' => [
                'discovery' => $baseUrl.'/api/x402/info',
                'protocol' => 'https://x402.org',
                'protocol_version' => 2,
                'donate' => $baseUrl.'/api/x402/donate',
                'network' => config('x402.network'),
                'facilitator' => $baseUrl.'/api/x402',
                'enabled' => (bool) config('x402.enabled', false),
                'paid_endpoints' => collect(config('x402.routes', []))->map(fn ($cfg, $route) => [
                    'route' => $route,
                    'price' => $cfg['price'],
                    'description' => $cfg['description'],
                ])->values()->all(),
            ],
        ]);
    }

    /**
     * AI Catalog for domain-level discovery of the MCP server.
     *
     * @see https://github.com/modelcontextprotocol/ext-server-card/blob/main/docs/discovery.md
     */
    public function aiCatalog(Request $request): JsonResponse
    {
        return $this->discoveryDocument($request, VatMcpServer::aiCatalog(), VatMcpServer::CATALOG_MEDIA_TYPE);
    }

    /**
     * SEP-2127 — MCP Server Card.
     *
     * @see https://github.com/modelcontextprotocol/ext-server-card/blob/main/schema.ts
     */
    public function mcpServerCard(Request $request): JsonResponse
    {
        return $this->discoveryDocument($request, VatMcpServer::card(), VatMcpServer::CARD_MEDIA_TYPE);
    }

    /**
     * A public discovery document: readable from browsers, cacheable for an hour and revalidated by ETag.
     *
     * @param  array<string, mixed>  $document
     */
    private function discoveryDocument(Request $request, array $document, string $mediaType): JsonResponse
    {
        $response = response()->json($document, 200, [
            'Content-Type' => $mediaType,
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET',
            'Access-Control-Allow-Headers' => 'Content-Type, If-None-Match',
            'Access-Control-Expose-Headers' => 'ETag',
        ], JSON_UNESCAPED_SLASHES);

        $response->setPublic()->setMaxAge(3600)->setEtag(hash('sha256', (string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * The card in the older SEP-1649 draft shape, kept for clients that already read it from .well-known.
     */
    public function mcpDraftServerCard(): JsonResponse
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        return response()->json([
            'serverInfo' => [
                'name' => VatMcpServer::NAME,
                'title' => VatMcpServer::TITLE,
                'version' => VatMcpServer::VERSION,
            ],
            'description' => VatMcpServer::description(),
            'protocolVersion' => VatMcpServer::latestProtocolVersion(),
            'protocolVersions' => VatMcpServer::PROTOCOL_VERSIONS,
            'transport' => [
                'type' => 'streamable-http',
                'endpoint' => VatMcpServer::endpoint(),
            ],
            'capabilities' => [
                'tools' => [
                    'listChanged' => false,
                ],
            ],
            'authentication' => ['required' => false],
            'instructions' => VatMcpServer::instructions(),
            'tools' => VatMcpServer::tools(),
            'documentation' => $baseUrl.'/mcp-server',
            'websiteUrl' => $baseUrl,
        ], 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    /**
     * ACP Discovery Document — /.well-known/acp.json
     * https://agenticcommerce.dev
     * https://github.com/agentic-commerce-protocol/agentic-commerce-protocol/pull/137
     */
    public function acpDiscovery(): JsonResponse
    {
        $baseUrl = rtrim(config('app.url'), '/');

        return response()->json([
            'protocol' => [
                'name' => 'acp',
                'version' => '2026-01-30',
                'supported_versions' => ['2026-01-30'],
                'documentation_url' => 'https://agenticcommerce.dev',
            ],
            'api_base_url' => $baseUrl.'/api',
            'transports' => ['rest'],
            'capabilities' => [
                'services' => ['checkout'],
                'extensions' => [
                    ['name' => 'vat_calculation', 'spec' => $baseUrl.'/api/v1/openapi.json'],
                ],
                'supported_currencies' => ['eur', 'usd'],
                'supported_locales' => ['en', 'de', 'fr', 'es', 'it', 'nl', 'pl', 'pt', 'sv', 'da', 'fi', 'el', 'cs', 'hu', 'ro', 'bg', 'hr', 'sk', 'sl', 'lt', 'lv', 'et', 'ga', 'mt'],
            ],
        ], 200, [
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
