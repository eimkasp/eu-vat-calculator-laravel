<?php

namespace App\Http\Middleware;

use App\Models\Country;
use App\Services\Seo\InternalLinkService;
use App\Support\PageCacheVersion;
use App\Support\Seo\SeoPolicy;
use App\Traits\TracksCountryViews;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the rendered HTML of public pages and serves it to every visitor without personal state, so only the first
 * one pays for the Livewire and Blade render. It runs inside the session, CSRF, language and header middleware:
 * visitors keep their own session, cookies and token, and only the render is skipped.
 */
class CacheGuestPages
{
    use TracksCountryViews;

    /**
     * Route names without `locale.`. Only pages whose set of URLs is limited: not the shared calculations, and not
     * the changes by year, which also answer to /year/02027.
     */
    private const ROUTES = [
        'about', 'blog.index', 'blog.show', 'brand', 'changelog', 'chrome-extension', 'contact', 'cross-border-vat',
        'donate', 'entity-map', 'home', 'html-sitemap', 'mcp-server', 'oss-vat-return', 'privacy', 'styleguide',
        'terms', 'tools', 'top-calculations', 'top-calculations.amount', 'vat-calculator', 'vat-calculator.country',
        'vat-changes', 'vat-changes.event', 'vat-changes.upcoming', 'vat-comparison', 'vat-comparisons', 'vat-dataset',
        'vat-map', 'vat-rates.categories', 'vat-rates.category', 'vat-rates.country', 'vat-rates.country-history',
        'vat-scenario-guide', 'vat-validation-api', 'vies-validator', 'vies-validator.country',
    ];

    /** What every session holds. Anything that is neither here nor below means a fresh render. */
    private const PLAIN_SESSION_KEYS = ['_token', '_previous', '_flash', 'locale'];

    /** Personal state, with the pages that show it. Every other page is the same with or without it. */
    private const PERSONAL_SESSION_KEYS = [
        'recent_countries' => ['home'],
        'hero_calc_history' => ['home', 'vat-calculator', 'vat-calculator.country'],
    ];

    /** The country chosen in the calculator, which the pages without a country of their own open with. */
    private const COUNTRY_COOKIE = 'hero_calc_country';

    private const COUNTRY_COOKIE_ROUTES = ['home', 'vat-calculator'];

    private const TOKEN = '__page_cache_csrf_token__';

    public function handle(Request $request, Closure $next): Response
    {
        $version = $this->isCacheable($request) ? rescue(fn () => PageCacheVersion::current(), null, false) : null;

        if ($version === null) {
            return $next($request);
        }

        $page = rescue(fn () => $this->read($request, $version['id']), null, false);

        if ($page !== null) {
            foreach ($page['views'] as [$countryId, $type, $metadata]) {
                $this->trackCountryView((new Country)->forceFill(['id' => $countryId]), $type, $metadata);
            }

            return response($page['html'], 200, $page['headers']);
        }

        // Only a visitor without any personal state fills the store, so nobody's state can end up in a stored page.
        $before = $request->session()->all();
        $mayStore = $version['settled']
            && ! Arr::hasAny($before, array_keys(self::PERSONAL_SESSION_KEYS))
            && ! $request->cookies->has(self::COUNTRY_COOKIE);

        // A page that hides a failure behind a message (VatMap) says so in the log only.
        $failed = false;
        Event::listen(function (MessageLogged $message) use (&$failed) {
            $failed = $failed || in_array($message->level, ['error', 'critical', 'alert', 'emergency'], true);
        });

        $response = $next($request);

        // A page that leaves more in the session than the country view has to run for every visitor.
        if ($mayStore && ! $failed && $before === Arr::except($request->session()->all(), ['recent_countries'])) {
            rescue(fn () => $this->store($request, $response, $version['id']), null, false);
        }

        return $response;
    }

    private function isCacheable(Request $request): bool
    {
        if (! config('cache.guest_pages') || ! $request->isMethod('GET')) {
            return false;
        }

        $route = preg_replace('/^locale\./', '', (string) $request->route()?->getName());

        return in_array($route, self::ROUTES, true)
            && $this->hasCanonicalUrl($request)
            // The open-ended comparisons of any two or three countries stay out.
            && ($route !== 'vat-comparison' || app(InternalLinkService::class)->isApprovedComparison(explode('-vs-', (string) $request->route('pair'))))
            && ! str_contains((string) $request->header('Accept'), 'text/markdown')
            && ! $request->hasHeader('X-Livewire')
            && ! $request->user()
            && ! $this->showsPersonalState($request, $route);
    }

    /**
     * The page's own address and nothing else: the canonical host, because a page prints the host it was asked on; no
     * query or body; and no other spelling of the path, which would store the same page over and over.
     */
    private function hasCanonicalUrl(Request $request): bool
    {
        $host = Str::after(app(SeoPolicy::class)->canonicalHost(), '://');

        return $request->getUri() === $request->getScheme().'://'.$host.'/'.ltrim($request->path(), '/')
            && preg_match('#^[a-z0-9/-]+$#D', $request->path()) === 1
            && $request->all() === [];
    }

    private function showsPersonalState(Request $request, string $route): bool
    {
        if (in_array($route, self::COUNTRY_COOKIE_ROUTES, true) && $request->cookies->has(self::COUNTRY_COOKIE)) {
            return true;
        }

        $session = $request->session();

        // An unknown key counts as shown on this page.
        foreach (array_diff(array_keys($session->all()), self::PLAIN_SESSION_KEYS) as $key) {
            if (in_array($route, self::PERSONAL_SESSION_KEYS[$key] ?? [$route], true)) {
                return true;
            }
        }

        return Arr::flatten((array) $session->get('_flash')) !== [];
    }

    /**
     * @return ?array{html: string, headers: array<string, list<string>>, views: list<array{int, string, array<string, mixed>}>}
     */
    private function read(Request $request, string $version): ?array
    {
        $page = Cache::store('pages')->get($request->getUri());

        if (! is_array($page) || $page['version'] !== $version || ! is_string($html = gzdecode($page['html']))) {
            return null;
        }

        return ['html' => str_replace(self::TOKEN, $request->session()->token(), $html)] + $page;
    }

    private function store(Request $request, Response $response, string $version): void
    {
        $html = $response->getContent();

        if ($response->getStatusCode() !== 200
            || ! is_string($html)
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || $response->headers->getCookies() !== []
            || Cookie::getQueuedCookies() !== []) {
            return;
        }

        $html = str_replace($request->session()->token(), self::TOKEN, $html);

        if ($this->containsSecret($html, $request->session())) {
            return;
        }

        Cache::store('pages')->put($request->getUri(), [
            'version' => $version,
            'html' => gzencode($html, 1), // The fastest level, so a page that has to be rendered costs little more than before.
            'headers' => array_filter($response->headers->allPreserveCaseWithoutCookies(), fn (string $name) => strtolower($name) !== 'date', ARRAY_FILTER_USE_KEY),
            'views' => $request->attributes->get('tracked_country_views', []),
        ], now()->addDay());
    }

    /** Whether the page still holds the visitor's token or session ID: in another case, as hex or inside base64. */
    private function containsSecret(string $html, Session $session): bool
    {
        foreach ([$session->token(), $session->getId()] as $secret) {
            $base64 = array_map(fn (int $offset) => substr(base64_encode(substr($secret, $offset)), 0, 48), [0, 1, 2]);

            foreach ([$secret, bin2hex($secret), ...$base64] as $form) {
                if (stripos($html, $form) !== false) {
                    return true;
                }
            }
        }

        return false;
    }
}
