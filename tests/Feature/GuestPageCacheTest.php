<?php

use App\Http\Middleware\CacheGuestPages;
use App\Models\Banner;
use App\Models\Country;
use App\Models\CountryAnalytic;
use App\Models\User;
use App\Models\VatRateRule;
use App\Support\PageCacheVersion;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

const GUEST_PAGES_HOST = 'https://eu-vat.info';

beforeEach(function () {
    config(['cache.guest_pages' => true, 'cache.stores.pages' => ['driver' => 'array', 'serialize' => true]]);
    $this->travelTo('2026-05-04 10:00:00');

    Country::factory()->withRates(19, 7)->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE']);
    Country::factory()->withRates(20, 10)->create(['name' => 'France', 'slug' => 'france', 'iso_code' => 'FR']);
    letPagesSettle();
});

/** A request from someone new. Tests share one session and one Livewire between requests, so both start over here. */
function visitPage(string $path, array $session = [], array $headers = []): TestResponse
{
    Livewire::flushState();
    session()->invalidate();
    session()->regenerateToken();

    return test()->withSession($session)->get(GUEST_PAGES_HOST.$path, $headers)->assertOk();
}

/** Component IDs are random, so a page that repeats them was not rendered again. */
function componentIds(TestResponse $page): array
{
    preg_match_all('/wire:id="(\w+)"/', $page->getContent(), $matches);

    return $matches[1];
}

function expectStored(string $path): string
{
    $ids = componentIds(visitPage($path));
    expect($ids)->not->toBeEmpty()->and(componentIds(visitPage($path)))->toBe($ids);

    return implode($ids);
}

function letPagesSettle(): void
{
    PageCacheVersion::current();
    test()->travel(PageCacheVersion::SETTLE_SECONDS)->seconds();
}

it('serves the page a fresh render would give, with the visitor\'s own token', function (string $path) {
    $normal = function (TestResponse $page) {
        $html = str_replace([session()->token(), ...componentIds($page)], '', $page->getContent());

        return preg_replace('/&quot;checksum&quot;:&quot;\w+/', '', $html);
    };
    $headers = fn (TestResponse $page) => collect($page->headers->all())->except(['date', 'set-cookie'])->all();

    config(['cache.guest_pages' => false]);
    $fresh = visitPage($path);
    [$html, $sent] = [$normal($fresh), $headers($fresh)];
    config(['cache.guest_pages' => true]);

    $first = visitPage($path);
    $token = session()->token();
    $second = visitPage($path);

    expect(componentIds($second))->toBe(componentIds($first))
        ->and($normal($second))->toBe($html)
        ->and($headers($second))->toEqual($sent)
        ->and($second->getContent())->toContain('data-csrf="'.session()->token().'"')->not->toContain($token);
})->with(['/', '/de', '/vat-calculator', '/vat-calculator/germany', '/el/vat-calculator/germany', '/changelog', '/oss-vat-return']);

it('asks the database only for the version when a page is stored', function () {
    expectStored('/');
    DB::enableQueryLog();
    visitPage('/');

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('counts a view of a stored country page like a rendered one', function () {
    visitPage('/vat-calculator/germany');
    $germany = Country::firstWhere('slug', 'germany');
    $france = Country::firstWhere('slug', 'france');

    visitPage('/vat-calculator/germany', ['recent_countries' => [$france->id]], ['User-Agent' => 'Second visitor']);

    expect(session('recent_countries'))->toBe([$germany->id, $france->id])
        ->and(CountryAnalytic::where('type', 'calculator-view')->where('country_id', $germany->id)->pluck('user_agent')->all())
        ->toBe(['Symfony', 'Second visitor']);

    visitPage('/', ['recent_countries' => session('recent_countries')])->assertSee('recent-countries-heading');
});

it('renders again as soon as something behind the page changes', function (Closure $change) {
    Banner::create(['title' => 'Notice', 'position' => 'sidebar', 'is_active' => true, 'starts_at' => now()->addHours(3)]);
    VatRateRule::create(['country_id' => Country::first()->id, 'category_slug' => 'books', 'category_name' => 'Books', 'rate_type' => 'reduced', 'rate' => 7, 'verified_at' => now()]);
    letPagesSettle();
    $before = expectStored('/');

    $change->call($this);

    // Not stored either while the smaller caches inside a page may still hold the old state.
    $after = componentIds(visitPage('/'));
    expect(implode($after))->not->toBe($before)->and(componentIds(visitPage('/')))->not->toBe($after);

    $this->travel(PageCacheVersion::SETTLE_SECONDS)->seconds();
    expect(expectStored('/'))->not->toBe($before);
})->with([
    'a rate' => fn () => Country::first()->update(['standard_rate' => 21]),
    'a check written past the model' => fn () => DB::table('countries')->limit(1)->update(['last_verified_at' => now()]),
    'a rate of goods' => fn () => DB::table('vat_rate_rules')->update(['verified_at' => now()]),
    'a banner that starts' => fn () => $this->travel(2)->hours(),
    'the next day' => fn () => $this->travelTo(now()->endOfDay()->addSecond()),
    'a cleared cache' => fn () => $this->artisan('cache:clear'),
]);

it('renders again after a deploy', function () {
    $public = Storage::fake('page-cache')->path('public');
    File::ensureDirectoryExists($public.'/build');
    touch($public.'/build/manifest.json', 1_700_000_000);
    app()->usePublicPath($public);
    letPagesSettle();
    $before = expectStored('/about');

    touch($public.'/build/manifest.json', 1_700_000_001);
    clearstatcache();

    expect(implode(componentIds(visitPage('/about'))))->not->toBe($before);
});

it('renders for a visitor whose page may differ, and keeps the stored page', function (string $path, Closure $visit) {
    $stored = expectStored($path);

    expect(implode(componentIds($visit->call($this))))->not->toBe($stored)
        ->and(implode(componentIds(visitPage($path))))->toBe($stored);
})->with([
    'viewed countries on the home page' => ['/', fn () => visitPage('/', ['recent_countries' => [1]])],
    'their calculations' => ['/vat-calculator/germany', fn () => visitPage('/vat-calculator/germany', ['hero_calc_history' => [['key' => 'x']]])],
    'the country chosen in the calculator' => ['/', fn () => $this->call('GET', GUEST_PAGES_HOST.'/', cookies: ['hero_calc_country' => 'france'])],
    'anything unknown in the session' => ['/about', fn () => visitPage('/about', ['added_by_a_new_feature' => 1])],
    'a flashed message' => ['/about', fn () => visitPage('/about', ['_flash' => ['old' => [], 'new' => ['status']]])],
    'Markdown' => ['/about', fn () => visitPage('/about', [], ['Accept' => 'text/markdown'])],
]);

it('never stores what is not a plain guest page', function (Closure $visit) {
    $visit->call($this);

    expect(Cache::store('pages')->getStore()->all())->toBe([]);
})->with([
    'a query string' => fn () => visitPage('/vat-calculator/germany?amount=5'),
    'another host' => fn () => $this->get('https://evil.example/about')->assertOk(),
    'another spelling' => fn () => $this->get(GUEST_PAGES_HOST.'/vat-calculator/%67ermany')->assertOk(),
    'a JSON body' => fn () => $this->json('GET', GUEST_PAGES_HOST.'/cross-border-vat', ['from' => 'france'])->assertOk(),
    'a Livewire request' => fn () => visitPage('/about', [], ['X-Livewire' => '1']),
    'a visitor with a history' => fn () => visitPage('/about', ['hero_calc_history' => [['key' => 'x']]]),
    'a HEAD request' => fn () => $this->head(GUEST_PAGES_HOST.'/about')->assertOk(),
    'a signed-in user' => fn () => $this->actingAs(User::factory()->create())->get(GUEST_PAGES_HOST.'/about')->assertOk(),
    'a page that hides a failure' => function () {
        Cache::put('vat_map_countries_v2', 'broken');
        visitPage('/vat-map');
    },
    'a page that is not there' => fn () => $this->get(GUEST_PAGES_HOST.'/vat-calculator/atlantis')->assertNotFound(),
    'a shared calculation' => fn () => visitPage('/vat-calculation/germany/100/19/exclude'),
    'an open-ended comparison' => function () {
        Country::factory()->create(['name' => 'Poland', 'slug' => 'poland', 'iso_code' => 'PL']);
        letPagesSettle();
        visitPage('/compare/france-vs-germany-vs-poland-vat');
    },
]);

it('keeps a page only without the token in any form', function (Closure $write, int $stored) {
    $request = Request::create(GUEST_PAGES_HOST.'/about');
    $request->setRouteResolver(fn () => (new Route('GET', 'about', []))->name('about'));
    $request->setLaravelSession(session()->driver());
    session()->regenerateToken();

    (new CacheGuestPages)->handle($request, fn () => response($write(session()->token()), 200, ['Content-Type' => 'text/html']));

    expect(Cache::store('pages')->getStore()->all())->toHaveCount($stored);
})->with([
    'as it is, which is replaced' => [fn (string $token) => $token, 1],
    'base64' => [fn (string $token) => base64_encode('token='.$token.';'), 0],
    'hex' => [fn (string $token) => bin2hex($token), 0],
]);

it('falls back to a normal render when the store is broken', function () {
    $path = Storage::fake('page-cache')->path('pages');
    config(['cache.stores.pages' => ['driver' => 'file', 'path' => $path]]);
    $stored = expectStored('/about');
    [$file] = File::allFiles($path);

    // Cut off, readable but damaged, and a disk that takes nothing.
    File::put($file, substr($file->getContents(), 0, 5000));
    expect(implode(componentIds(visitPage('/about'))))->not->toBe($stored);

    $page = Cache::store('pages')->get(GUEST_PAGES_HOST.'/about');
    Cache::store('pages')->put(GUEST_PAGES_HOST.'/about', ['html' => substr($page['html'], 0, 5000)] + $page);
    visitPage('/about')->assertSee('</html>', false);

    File::deleteDirectory($path);
    File::put($path, 'not a directory');
    visitPage('/about')->assertSee('</html>', false);
});
