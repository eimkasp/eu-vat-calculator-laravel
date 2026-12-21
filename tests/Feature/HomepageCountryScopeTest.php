<?php

use App\Livewire\HeroCalculator;
use App\Livewire\Home;
use App\Models\Country;
use App\Models\VatRateChange;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('lists EU member states only on the homepage', function () {
    Cache::clear();

    Country::factory()->create([
        'name' => 'Lithuania',
        'slug' => 'lithuania',
        'iso_code' => 'LT',
        'standard_rate' => 21,
        'is_eu_member' => true,
    ]);

    Country::factory()->create([
        'name' => 'Switzerland',
        'slug' => 'switzerland',
        'iso_code' => 'CH',
        'standard_rate' => 8.1,
        'is_eu_member' => false,
    ]);

    Livewire::test(Home::class)
        ->assertViewHas('countries', fn ($countries) => $countries->pluck('name')->all() === ['Lithuania'])
        ->assertSee('Lithuania');
});

it('groups supported non-EU countries separately in the homepage calculator', function () {
    Cache::clear();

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

    $countries = Livewire::test(HeroCalculator::class)->instance()->countries;

    expect(array_column($countries, 'name'))->toBe(['Germany', 'Switzerland'])
        ->and(array_column($countries, 'group'))->toBe(['eu', 'other_europe']);
});

it('labels the countries with a rate change in the year of the next scheduled change', function () {
    $this->travelTo('2026-12-21 12:00:00');
    Cache::clear();

    $change = fn (string $name, string $iso, string $date) => VatRateChange::factory()->create([
        'country_id' => Country::factory()->create(['name' => $name, 'slug' => strtolower($name), 'iso_code' => $iso, 'is_eu_member' => $iso !== 'CH'])->id,
        'change_date' => $date,
    ]);
    $change('Denmark', 'DK', '2027-07-01');
    $change('Sweden', 'SE', '2028-01-01');
    $change('Finland', 'FI', '2026-01-01');
    $change('Switzerland', 'CH', '2027-01-01');

    $this->get('/')
        ->assertOk()
        ->assertSee('aria-label="Changes in 2027: Denmark"', false)
        ->assertSee('/vat-rates/denmark/history', false)
        ->assertDontSee('Changes in 2027: Sweden')
        ->assertDontSee('Changes in 2027: Finland')
        ->assertDontSee('Changes in 2027: Switzerland');
    $this->get('/de')->assertOk()->assertSee('Änderungen 2027');

    // Once the last change of 2027 is in force, the label moves on to 2028.
    $this->travelTo('2027-07-02 12:00:00');
    Cache::clear();
    $this->get('/')->assertSee('aria-label="Changes in 2028: Sweden"', false)->assertDontSee('Changes in 2027');
});

it('shows no label when no change is scheduled', function () {
    Cache::clear();
    Country::factory()->create(['name' => 'Denmark', 'slug' => 'denmark', 'iso_code' => 'DK', 'is_eu_member' => true]);

    $this->get('/')->assertOk()->assertDontSee('Changes in 20');
});
