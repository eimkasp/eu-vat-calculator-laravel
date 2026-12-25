<?php

use App\Models\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Carbon::setTestNow('2026-12-25 12:00:00');

    Country::factory()->create([
        'name' => 'Austria', 'slug' => 'austria', 'iso_code' => 'AT', 'is_eu_member' => true, 'currency_code' => 'EUR',
        'standard_rate' => 20, 'reduced_rate' => '10 / 13', 'super_reduced_rate' => 4.9, 'parking_rate' => null,
        'updated_at' => '2026-11-03 08:00:00',
    ]);
});

it('shows every reduced rate and no zero rate on the AMP pages', function (string $url) {
    $this->get($url)
        ->assertOk()
        ->assertSee('10% / 13%')
        ->assertSee('4.9%')
        ->assertDontSee('4.90%')
        ->assertDontSee('Zero');
})->with(['/amp', '/amp/vat-rates', '/amp/vat-calculator/austria']);

it('dates the AMP rate lists by the data instead of today', function (string $url) {
    $this->get($url)->assertOk()->assertSee('Rates updated 3 November 2026.')->assertDontSee('December');

    Country::query()->toBase()->update(['last_verified_at' => '2026-12-21 05:15:00']);
    Cache::flush();

    $this->get($url)->assertOk()->assertSee('Rates checked 21 December 2026.');
})->with(['/amp', '/amp/vat-rates']);
