<?php

use App\Models\Country;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('calculates country rank correctly', function () {
    Country::factory()->create(['standard_rate' => 25, 'slug' => 'country-high']);
    Country::factory()->create(['standard_rate' => 20, 'slug' => 'country-mid']);
    Country::factory()->create(['standard_rate' => 15, 'slug' => 'country-low']);

    $highCountry = Country::where('slug', 'country-high')->first();
    $midCountry = Country::where('slug', 'country-mid')->first();
    $lowCountry = Country::where('slug', 'country-low')->first();

    expect($highCountry->countryRank())->toBe(3);
    expect($midCountry->countryRank())->toBe(2);
    expect($lowCountry->countryRank())->toBe(1);
});

it('returns sitemap urls correctly', function () {
    $country = Country::factory()->create(['slug' => 'test-country']);

    $url = $country->toSitemapTag();

    expect($url)->toBeString()
        ->and($url)->toContain('/vat-calculator/test-country');
});

it('handles equal standard rates in ranking', function () {
    Country::factory()->create(['standard_rate' => 20, 'slug' => 'country-1']);
    Country::factory()->create(['standard_rate' => 20, 'slug' => 'country-2']);

    $country1 = Country::where('slug', 'country-1')->first();
    $country2 = Country::where('slug', 'country-2')->first();

    // Both should have the same rank since they have the same rate
    expect($country1->countryRank())->toBe($country2->countryRank());
});
