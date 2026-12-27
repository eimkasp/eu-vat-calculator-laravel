<?php

use App\Models\Country;
use App\Services\BlogPostRepository;

beforeEach(function () {
    Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'reduced_rate' => 7,
        'is_eu_member' => true,
        'vies_available' => true,
    ]);
});

it('serves publisher trust pages with UAB BusinessPress details and independence notice', function (string $path, string $heading) {
    $this->get($path)
        ->assertOk()
        ->assertSee($heading)
        ->assertSee('UAB BusinessPress')
        ->assertSee('privacy@businesspress.io')
        ->assertSee('not affiliated with', false);
})->with([
    'about' => ['/about', 'About EU VAT Info'],
    'contact' => ['/contact', 'Contact us'],
    'terms' => ['/terms', 'Terms of use'],
]);

it('names the publisher under the logo in the header', function (string $path, string $label) {
    $header = str($this->get($path)->assertOk()->getContent())->betweenFirst('<header', '</header>');

    expect((string) $header)->toContain($label);
})->with([
    'English' => ['/', 'Powered by BusinessPress'],
    'German' => ['/de', 'Betrieben von BusinessPress'],
    'inner page' => ['/vat-changes', 'Powered by BusinessPress'],
]);

it('canonicalizes translated trust pages to English and lists them in sitemaps and footer', function () {
    foreach (['/about', '/contact', '/terms'] as $path) {
        $this->get('/de'.$path)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://eu-vat.info'.$path.'">', false)
            ->assertDontSee('hreflang=', false);
    }

    $coreSitemap = $this->get('/sitemaps/core.xml')->assertOk();
    foreach (['/about', '/contact', '/terms'] as $path) {
        $coreSitemap->assertSee('<loc>https://eu-vat.info'.$path.'</loc>', false);
    }

    $this->get('/')
        ->assertOk()
        ->assertSee('UAB BusinessPress')
        ->assertSee('href="/about"', false)
        ->assertSee('href="/contact"', false)
        ->assertSee('href="/terms"', false)
        ->assertSee('href="https://pdfcheck.online/"', false);

    $sitemap = $this->get('/sitemap')
        ->assertOk()
        ->assertSee('href="/about"', false)
        ->assertSee('href="/contact"', false)
        ->assertSee('href="/terms"', false);

    expect(str($sitemap->getContent())->betweenFirst('<main', '</main>')->toString())->toContain('href="https://pdfcheck.online/"');
});

it('renders editorial VAT reference sections on the homepage and generic calculator', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee(__('ui.home_page.guide_heading'))
        ->assertSee(__('ui.home_page.guide_formulas_title'));

    $this->get('/vat-calculator')
        ->assertOk()
        ->assertSee(__('ui.calculator.guide_heading'))
        ->assertSee(__('ui.calculator.guide_remove_title'));
});

it('renders expanded practical content across all VAT scenario guides', function (string $slug, array $guide) {
    $this->get('/vat-guides/'.$slug)
        ->assertOk()
        ->assertSee($guide['title'])
        ->assertSee('Who accounts for VAT')
        ->assertSee('Worked example: '.$guide['worked_example']['title'])
        ->assertSee('Invoicing and documentation requirements')
        ->assertSee('Pre-invoice compliance checklist')
        ->assertSee('Frequently asked questions')
        ->assertSee('"@type":"FAQPage"', false);
})->with(function () {
    $scenarios = require __DIR__.'/../../config/vat-scenarios.php';

    return collect($scenarios)->mapWithKeys(fn (array $guide, string $slug) => [$slug => [$slug, $guide]])->all();
});

it('publishes and renders every blog article with sources', function () {
    $posts = app(BlogPostRepository::class)->all();

    expect($posts->count())->toBeGreaterThanOrEqual(8);

    $index = $this->get('/blog')->assertOk();

    foreach ($posts as $post) {
        $index->assertSee($post['title']);
        expect($post['sources'])->not->toBeEmpty();

        $this->get('/blog/'.$post['slug'])
            ->assertOk()
            ->assertSee($post['title'])
            ->assertSee($post['sources'][0]['title']);
    }
});
