<?php

use App\Models\Country;
use App\Models\VatRate;
use Carbon\CarbonImmutable;

it('emits one canonical on country calculators', function () {
    Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'is_eu_member' => true,
    ]);

    $response = $this->get('/vat-calculator/germany');
    $html = $response->getContent();

    $response->assertOk();
    expect(substr_count($html, '<link rel="canonical"'))->toBe(1)
        ->and(substr_count($html, '<meta property="og:url"'))->toBe(1);
});

it('limits popular calculation pages to EU members and writes a useful amount description', function () {
    Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'is_eu_member' => true,
    ]);
    Country::factory()->create([
        'name' => 'Switzerland',
        'slug' => 'switzerland',
        'iso_code' => 'CH',
        'standard_rate' => 8.1,
        'is_eu_member' => false,
    ]);

    $this->get('/top-vat-calculations/100')
        ->assertOk()
        ->assertSee('VAT on €100 in all 1 EU member states')
        ->assertSee('standard rates from 19% to 19%')
        ->assertDontSee('Switzerland');
});

it('keeps VAT history facets out of the index while preserving the canonical archive', function () {
    $country = Country::factory()->create(['is_eu_member' => true]);

    $this->get('/vat-changes?country='.$country->id.'&type=standard')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-changes">', false);
});

it('uses data timestamps for dataset and comparison sitemap entries', function () {
    $germany = Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'is_eu_member' => true,
    ]);
    $germany->timestamps = false;
    $germany->forceFill(['updated_at' => CarbonImmutable::parse('2025-02-03T09:00:00+00:00')])->saveQuietly();

    $france = Country::factory()->create([
        'name' => 'France',
        'slug' => 'france',
        'iso_code' => 'FR',
        'is_eu_member' => true,
    ]);
    $france->timestamps = false;
    $france->forceFill(['updated_at' => CarbonImmutable::parse('2025-04-05T09:00:00+00:00')])->saveQuietly();

    $xml = $this->get('/sitemaps/core.xml')->assertOk()->getContent();

    expect($xml)
        ->toContain("<loc>https://eu-vat.info/datasets/eu-vat-rates</loc>\n        <lastmod>2025-04-05T09:00:00")
        ->toContain("<loc>https://eu-vat.info/compare/germany-vs-france-vat</loc>\n        <lastmod>2025-04-05T09:00:00");
});

it('uses the latest related record timestamp for country history sitemap entries', function () {
    $country = Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'is_eu_member' => true,
    ]);
    $country->timestamps = false;
    $country->forceFill(['updated_at' => CarbonImmutable::parse('2025-01-01T09:00:00+00:00')])->saveQuietly();

    $rate = VatRate::create([
        'country_id' => $country->id,
        'type' => 'standard',
        'rate' => 19,
        'effective_from' => '2025-01-01',
    ]);
    $rate->timestamps = false;
    $rate->forceFill(['updated_at' => CarbonImmutable::parse('2025-06-07T09:00:00+00:00')])->saveQuietly();

    $xml = $this->get('/sitemaps/changes.xml')->assertOk()->getContent();

    expect($xml)->toContain("<loc>https://eu-vat.info/vat-rates/germany/history</loc>\n        <lastmod>2025-06-07T09:00:00");
});
