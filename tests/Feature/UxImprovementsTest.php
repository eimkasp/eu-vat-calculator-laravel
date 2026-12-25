<?php

use App\Models\Country;
use App\Support\EuropeMapSvg;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'reduced_rate' => 7,
        'super_reduced_rate' => null,
        'parking_rate' => null,
    ]);

    Country::factory()->create([
        'name' => 'France',
        'slug' => 'france',
        'iso_code' => 'FR',
        'standard_rate' => 20,
        'reduced_rate' => 10,
        'super_reduced_rate' => 2.1,
        'parking_rate' => null,
    ]);

    Country::factory()->create([
        'name' => 'Hungary',
        'slug' => 'hungary',
        'iso_code' => 'HU',
        'standard_rate' => 27,
        'reduced_rate' => 18,
        'super_reduced_rate' => 5,
        'parking_rate' => null,
    ]);
});

// ── /vat-changes route is enabled (VAT History page) ──────────────────────

it('shows vat rate history link in footer', function () {
    $response = $this->get('/');
    $response->assertStatus(200);
    expect($response->getContent())->toContain('VAT rate history');
});

// ── VAT Map improvements ───────────────────────────────────────────────────

it('shows the map and links every country rate to its calculator', function () {
    $this->get('/vat-map')
        ->assertStatus(200)
        ->assertSee('European VAT rates map')
        ->assertSee('class="eu-map"', false)
        ->assertSee('data-iso="DE"', false)
        ->assertSee('All VAT rates at a glance')
        ->assertSeeInOrder(['Hungary', '27%', 'France', '20%', 'Germany', '19%'])
        ->assertSee('href="/vat-calculator/germany"', false);
});

it('renders an accessible choropleth with a colour bucket per country', function () {
    $svg = EuropeMapSvg::render(Country::query()->get(), 'map-title');

    expect($svg)
        ->toContain('aria-labelledby="map-title"')
        ->toContain('data-iso="HU"')
        ->toContain('class="eu-map-region eu-map-b4"')
        ->toContain('aria-label="Germany, Standard 19%"')
        ->toContain('role="button"')
        ->and(EuropeMapSvg::bucket(17))->toBe(0)
        ->and(EuropeMapSvg::bucket(21.5))->toBe(2)
        ->and(EuropeMapSvg::bucket(27))->toBe(4);
});

// ── Calculator compactness (view assertions) ───────────────────────────────

// ── XML sitemap is valid and accessible ─────────────────────────────────────

// ── robots.txt and llms.txt exclude vat-changes ────────────────────────────

it('robots txt does not reference vat-changes', function () {
    $content = file_get_contents(public_path('robots.txt'));
    expect($content)->not->toContain('vat-changes');
});
