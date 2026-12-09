<?php

use App\Models\Country;
use Illuminate\Support\Facades\Route;

function indexingCountry(array $overrides = []): Country
{
    return Country::factory()->create(array_merge([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'is_eu_member' => true,
    ], $overrides));
}

it('redirects the legacy SEO hosts to the canonical host', function (string $host) {
    $response = $this->get("https://{$host}/vat-calculator/germany?amount=100");

    $response->assertRedirect('https://eu-vat.info/vat-calculator/germany?amount=100');
    expect($response->getStatusCode())->toBe(301);
})->with(['vat.businesspress.io', 'www.eu-vat.info']);

it('keeps the method of a POST sent to the legacy host', function () {
    Route::post('/legacy-host-probe', fn () => 'ok')->middleware('web');

    $response = $this->post('https://vat.businesspress.io/legacy-host-probe');

    $response->assertRedirect('https://eu-vat.info/legacy-host-probe');
    expect($response->getStatusCode())->toBe(308);
});

it('answers the API on the legacy host without a redirect', function () {
    indexingCountry();

    $this->getJson('https://vat.businesspress.io/api/v1/countries')->assertOk();
});

it('indexes every supported language by default and links them with hreflang', function () {
    $locales = array_keys(config('translation.supported_languages'));

    expect(config('seo.indexable_locales'))->toBe([]);

    $german = $this->get('/de')
        ->assertOk()
        ->assertSee('<meta name="robots" content="index, follow">', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/de">', false)
        ->assertSee('hreflang="x-default"', false);

    foreach ($locales as $locale) {
        $german->assertSee('hreflang="'.$locale.'"', false);
    }

    expect(substr_count($german->getContent(), '<link rel="alternate" hreflang='))->toBe(count($locales) + 1);
});

it('limits indexing to the locales named in configuration', function () {
    config()->set('seo.indexable_locales', ['en', 'de']);

    $this->get('/')
        ->assertSee('<meta name="robots" content="index, follow">', false)
        ->assertSee('hreflang="de"', false)
        ->assertDontSee('hreflang="fr"', false);

    $this->get('/fr')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/fr">', false)
        ->assertDontSee('hreflang=', false);
});

it('keeps all shared calculation pages out of the index and canonicalizes them to the country calculator', function (string $path) {
    indexingCountry();

    $this->get($path)
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-calculator/germany">', false)
        ->assertDontSee('hreflang=', false);
})->with([
    'English, adding VAT' => '/vat-calculation/germany/1000/19/exclude',
    'English, removing VAT' => '/vat-calculation/germany/10000/19/include',
    'German' => '/de/vat-calculation/germany/100/19/exclude',
    'Portuguese' => '/pt/vat-calculation/germany/2500/19/include',
]);

it('keeps arbitrary calculations out of the index', function (string $path) {
    indexingCountry();
    indexingCountry(['name' => 'Switzerland', 'slug' => 'switzerland', 'iso_code' => 'CH', 'standard_rate' => 8.1, 'is_eu_member' => false]);

    $this->get($path)
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-calculator/'.(str_contains($path, 'switzerland') ? 'switzerland' : 'germany').'">', false)
        ->assertDontSee('hreflang=', false);
})->with([
    'an amount nobody lists' => '/vat-calculation/germany/1234.56/19/exclude',
    'a round amount that is not a top amount' => '/vat-calculation/germany/1001/19/exclude',
    'a reduced rate' => '/vat-calculation/germany/1000/7/exclude',
    'an arbitrary rate' => '/vat-calculation/germany/1000/19.5/include',
    'a translated random amount' => '/de/vat-calculation/germany/1234/19/exclude',
    'a country outside the EU at its standard rate' => '/vat-calculation/switzerland/1000/8.1/exclude',
]);

it('redirects non-canonical calculation URLs permanently', function (string $path, string $target) {
    indexingCountry();

    $response = $this->get($path);

    $response->assertRedirect($target);
    expect($response->getStatusCode())->toBe(301);
})->with([
    'trailing zeros' => ['/vat-calculation/germany/1000.00/19.00/exclude', '/vat-calculation/germany/1000/19/exclude'],
    'one trailing zero' => ['/vat-calculation/germany/1000.50/19.0/include', '/vat-calculation/germany/1000.5/19/include'],
    'a language and a query string' => ['/pt/vat-calculation/germany/100.00/19.00/exclude?utm_source=mail', '/pt/vat-calculation/germany/100/19/exclude?utm_source=mail'],
]);

it('serves canonical calculation URLs without redirecting', function () {
    indexingCountry();

    $this->get('/vat-calculation/germany/1000.5/19/exclude')->assertOk();
});

it('omits thin calculation and matrix pages from the sitemap and serves sitemaps without session cookies', function () {
    indexingCountry();

    $index = $this->get('/sitemap.xml')
        ->assertOk()
        ->assertDontSee('https://eu-vat.info/sitemaps/calculations.xml', false);

    expect($index->headers->getCookies())->toBeEmpty();

    $this->get('/sitemaps/calculations.xml')->assertNotFound();

    $core = $this->get('/sitemaps/core.xml')
        ->assertOk()
        ->assertDontSee('/top-vat-calculations', false)
        ->assertDontSee('<loc>https://eu-vat.info/sitemap</loc>', false);

    expect($core->headers->getCookies())->toBeEmpty();

    foreach (['/top-vat-calculations', '/top-vat-calculations/1000', '/de/top-vat-calculations/1000', '/sitemap'] as $path) {
        $this->get($path)
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertDontSee('hreflang=', false);
    }
});

it('links directly to country calculators and VIES validators from the homepage', function () {
    indexingCountry(['vies_available' => true]);

    $this->get('/')
        ->assertOk()
        ->assertSee('href="/vat-calculator/germany"', false)
        ->assertSee('href="/vat-number-validator/germany"', false);
});

it('marks sitewide footer links to legal and utility pages as nofollow while keeping core SEO links followed', function () {
    $response = $this->get('/')->assertOk();

    foreach (['/privacy', '/terms', '/contact', '/donate', '/changelog', '/sitemap', '/styleguide', '/brand', '/llms.txt', '/sitemap.xml'] as $path) {
        $response->assertSee('href="'.$path.'" rel="nofollow"', false);
    }

    $response
        ->assertSee('href="/vat-calculator" class=', false)
        ->assertSee('href="/vat-number-validator" class=', false)
        ->assertSee('href="/vat-map" class=', false);
});
