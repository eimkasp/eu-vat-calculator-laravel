<?php

use App\Models\Country;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;

beforeEach(function () {
    Country::factory()->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE', 'standard_rate' => 19, 'reduced_rate' => 7, 'is_eu_member' => true]);
});

afterEach(function () {
    SupportDisablingBackButtonCache::$disableBackButtonCache = false;
});

it('keeps every script out of Cloudflare Rocket Loader so the theme and the calculator run on time', function (string $path) {
    $this->app['env'] = 'production';
    config()->set('app.data_domain', 'eu-vat.info');

    $html = $this->get($path)->assertOk()->getContent();

    preg_match_all('/<script\b(?![^>]*type="application\/ld\+json")[^>]*>/', $html, $scripts);

    expect($scripts[0])->not->toBeEmpty();

    foreach ($scripts[0] as $script) {
        expect($script)->toContain('data-cfasync="false"');
    }
})->with(['/', '/vat-calculator/germany', '/vat-number-validator', '/de/vat-map', '/public/embed/germany']);

it('lets public pages into the back/forward cache while they still revalidate', function (string $path) {
    $response = $this->get($path)->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-cache')
        ->toContain('private')
        ->not->toContain('no-store')
        ->and($response->headers->has('Expires'))->toBeFalse()
        ->and($response->headers->has('Pragma'))->toBeFalse();
})->with(['/', '/vat-calculator/germany', '/de/vat-number-validator', '/vat-map']);

it('keeps the admin panel out of every cache', function () {
    expect($this->get('/admin/login')->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends public files without a session or cookies', function (string $path) {
    $response = $this->get($path)->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(request()->hasSession())->toBeFalse()
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
})->with([
    '/llms.txt', '/llms-full.txt', '/search-index.json?locale=de', '/datasets/eu-vat-rates.csv', '/datasets/eu-vat-rates.json',
    '/styleguide.md', '/styleguide/design.tokens.json', '/brand/eu-vat-info-mark.svg', '/.well-known/api-catalog', '/.well-known/agent-skills/index.json',
    '/.well-known/acp.json', '/platform/v2/x402/discovery/resources', '/amp', '/amp/vat-rates', '/amp/vat-calculator/germany',
]);

it('redirects old addresses without a session or cookies', function (string $from, string $to) {
    config()->set('seo.legacy_hosts', ['old.example']);

    $response = $this->get($from)->assertStatus(301);

    expect($response->headers->get('Location'))->toEndWith($to)
        ->and($response->headers->getCookies())->toBe([])
        ->and(request()->hasSession())->toBeFalse();
})->with([
    ['/country/germany', '/vat-calculator/germany'],
    ['/de/country/germany/history', '/de/vat-calculator/germany'],
    ['/vat-calculator/de', '/vat-calculator/germany'],
    ['/calculation?country=germany&amount=100&rate=19', '/vat-calculation/germany/100/19/exclude'],
    ['http://old.example/vat-map', '/vat-map'],
]);

it('links each language to the same page in that language', function () {
    $this->get('/de/vat-calculator/germany?amount=100')
        ->assertOk()
        ->assertSee('href="/vat-calculator/germany?amount=100" lang="en"', false)
        ->assertSee('href="/fr/vat-calculator/germany?amount=100" lang="fr"', false)
        ->assertDontSee('href="/lang/', false);

    $this->get('/embed')
        ->assertOk()
        ->assertSee('href="/de" lang="de"', false);
});

it('answers a missing file with a line of text and a missing page with the 404 page', function () {
    foreach (['/build/assets/app-old.js', '/apple-touch-icon.png', '/de/backup.sql', '/wp-admin/setup-config.php', '/blog/wp-content/x'] as $path) {
        $response = $this->get($path)->assertNotFound()->assertContent('Not found');

        expect($response->headers->get('Cache-Control'))->not->toContain('public');
    }

    // A route of the site that ends like a file, a page without an extension and the API keep their own answers.
    foreach (['/og/en/vat-calculator/atlantis-000000000000.png', '/no-such-page', '/vat-calculator/atlantis'] as $path) {
        $this->get($path)->assertNotFound()->assertSee(__('ui.error_404.heading'));
    }

    $this->get('/api/nothing.json')->assertNotFound()->assertHeader('Content-Type', 'application/json');
});

it('fits the Europe map paths inside the rendered view and keeps one shape per country', function () {
    $svg = file_get_contents(resource_path('images/europe.svg'));

    expect(strlen($svg))->toBeLessThan(40_000)
        ->and(preg_match_all('/<path d="[^"]+" id="([A-Z]{2})"/', $svg))->toBe(45);
});

it('makes a new visitor download nothing but the offline page in the background', function () {
    preg_match('/urlsToCache = \[(.*?)\]/s', file_get_contents(public_path('sw.js')), $list);
    preg_match_all("/'([^']+)'/", $list[1], $urls);

    expect($urls[1])->toBe(['/offline.html'])
        ->and(public_path('offline.html'))->toBeFile();
});
