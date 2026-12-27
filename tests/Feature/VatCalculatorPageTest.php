<?php

use App\Models\Country;

beforeEach(function () {
    // Create test countries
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
});

it('loads the main vat calculator page with the calculator and the map', function () {
    $this->get('/vat-calculator')
        ->assertStatus(200)
        ->assertSee('European')
        ->assertSee('Calculate VAT')
        ->assertSeeLivewire('hero-calculator')
        ->assertSee('Add VAT')
        ->assertSee('Remove VAT')
        ->assertSee('class="eu-map"', false)
        ->assertSee('data-iso="FR"', false);
});

it('shows multiple vat rates for country with reduced rates', function () {
    $country = Country::where('slug', 'france')->first();

    $this->get("/vat-calculator/{$country->slug}")
        ->assertStatus(200)
        ->assertSee('France VAT rates and formulas')
        ->assertSee($country->standard_rate.'%')
        ->assertSee($country->reduced_rate.'%')
        ->assertSee($country->super_reduced_rate.'%');
});

it('renders country specific seo and heading for calculator slug pages', function () {
    $luxembourg = Country::factory()->create([
        'name' => 'Luxembourg',
        'slug' => 'luxembourg',
        'iso_code' => 'LU',
        'standard_rate' => 17,
    ]);

    $this->get('/vat-calculator/luxembourg')
        ->assertStatus(200)
        ->assertSee('<title>Luxembourg VAT Calculator — 17% Standard Rate', false)
        ->assertSee('<meta name="title" content="Luxembourg VAT Calculator — 17% Standard Rate', false)
        ->assertSee('<link rel="canonical" href="https://eu-vat.info/vat-calculator/'.$luxembourg->slug.'">', false)
        ->assertSee('Luxembourg')
        ->assertSee('VAT Calculator')
        ->assertSee('Current standard rate is 17%')
        ->assertDontSee('<title>Germany VAT Calculator', false);
});

it('displays schema.org json-ld on country page', function () {
    $country = Country::where('slug', 'france')->first();

    $response = $this->get("/vat-calculator/{$country->slug}")
        ->assertStatus(200);

    expect($response->getContent())
        ->toContain('application/ld+json')
        ->toContain('WebApplication')
        ->toContain('FinanceApplication')
        ->toContain($country->name);
});

it('renders country calculators as a compact reference workspace', function () {
    $response = $this->get('/vat-calculator/germany')
        ->assertOk()
        ->assertSee('data-country-atmosphere', false)
        ->assertSee('data-country-header', false)
        ->assertSee('x-data="rateField(', false)
        ->assertSee('data-calculator-surface="country-image"', false)
        ->assertSee('data-country-reference', false)
        ->assertSee('Germany VAT guide')
        ->assertDontSee(__('ui.calculator.full_calculator'));

    $html = $response->getContent();

    expect($html)
        ->toContain('data-country-atmosphere class="hero-field"')
        ->toContain('<div class="hero-ground" aria-hidden="true"')
        ->and(strpos($html, 'data-country-header'))
        ->toBeLessThan(strpos($html, 'id="hero-calculator"'))
        ->and(strpos($html, 'id="hero-calculator"'))
        ->toBeLessThan(strpos($html, 'data-country-reference'));
});

it('renders a grouped country directory without a horizontal carousel', function () {
    config()->set('calculator.additional_country_slugs', ['norway']);
    cache()->forget('calculator_country_directory_v2');

    Country::factory()->create([
        'name' => 'Norway',
        'slug' => 'norway',
        'iso_code' => 'NO',
        'standard_rate' => 25,
        'is_eu_member' => false,
    ]);

    $this->get('/vat-calculator/germany')
        ->assertOk()
        ->assertSee('data-country-directory', false)
        ->assertSee('Browse all country calculators')
        ->assertSee('European Union')
        ->assertSee('Other European countries')
        ->assertDontSee('snap-x')
        ->assertDontSee('overflow-x-auto');
});

it('reserves mobile navigation clearance for calculator results', function () {
    $this->get('/vat-calculator/germany')
        ->assertOk()
        ->assertSee('mobile-nav-safe', false)
        ->assertSee('id="hero-calculator" class="scroll-mb-24', false);
});
