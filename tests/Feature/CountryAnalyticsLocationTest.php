<?php

use App\Services\CountryAnalyticsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Stevebauman\Location\Facades\Location;
use Stevebauman\Location\Position;

function analyticsPosition(string $country, string $city): Position
{
    $position = new Position;
    $position->countryName = $country;
    $position->cityName = $city;

    return $position;
}

it('looks a public address up once and reuses the answer', function () {
    Location::shouldReceive('get')->once()->with('81.2.69.142')->andReturn(analyticsPosition('United Kingdom', 'London'));

    expect(CountryAnalyticsService::locate('81.2.69.142'))->toBe(['location_country' => 'United Kingdom', 'location_city' => 'London'])
        ->and(CountryAnalyticsService::locate('81.2.69.142'))->toBe(['location_country' => 'United Kingdom', 'location_city' => 'London']);
});

it('never looks up private addresses', function () {
    Location::shouldReceive('get')->never();

    expect(CountryAnalyticsService::locate('10.1.2.3'))->toBe(['location_country' => null, 'location_city' => null])
        ->and(CountryAnalyticsService::locate(null))->toBe(['location_country' => null, 'location_city' => null]);
});

it('remembers a failed lookup for an hour only', function () {
    Location::shouldReceive('get')->twice()->with('8.8.8.8')->andReturn(false, analyticsPosition('United States', 'Mountain View'));

    expect(CountryAnalyticsService::locate('8.8.8.8'))->toBe(['location_country' => null, 'location_city' => null])
        ->and(CountryAnalyticsService::locate('8.8.8.8'))->toBe(['location_country' => null, 'location_city' => null]);

    $this->travel(61)->minutes();

    expect(CountryAnalyticsService::locate('8.8.8.8'))->toBe(['location_country' => 'United States', 'location_city' => 'Mountain View']);
});

it('keeps a lookup failure from breaking tracking', function () {
    Location::shouldReceive('get')->once()->andThrow(new RuntimeException('Service unavailable'));

    expect(CountryAnalyticsService::locate('1.1.1.1'))->toBe(['location_country' => null, 'location_city' => null])
        ->and(Cache::has('geoip:'.hash('sha256', '1.1.1.1')))->toBeTrue();
});

it('asks a failing service once per pause instead of once per visitor', function (Closure $failure) {
    Http::fake(['*' => $failure]);

    foreach (range(1, 10) as $visitor) {
        expect(CountryAnalyticsService::locate("81.2.69.$visitor"))->toBe(['location_country' => null, 'location_city' => null]);
    }

    // The first visitor asks the main service and the three fallbacks; the others were never asked about.
    Http::assertSentCount(4);
    expect(Cache::has('geoip:'.hash('sha256', '81.2.69.1')))->toBeTrue()
        ->and(Cache::has('geoip:'.hash('sha256', '81.2.69.2')))->toBeFalse();
})->with([
    'refusing' => [fn () => fn () => Http::response('', 429)],
    'not answering' => [fn () => Http::failedConnection()],
]);

it('keeps locating visitors through the other services while one is paused', function () {
    Http::fake([
        'ip-api.com/*' => Http::failedConnection(),
        'api.ip2location.io/*' => Http::response(['country_name' => 'Lithuania', 'city_name' => 'Vilnius']),
    ]);

    foreach (range(1, 5) as $visitor) {
        expect(CountryAnalyticsService::locate("81.2.69.$visitor"))->toBe(['location_country' => 'Lithuania', 'location_city' => 'Vilnius']);
    }

    expect(Http::recorded(fn ($request) => str_contains($request->url(), 'ip-api.com')))->toHaveCount(1);
});

it('does not pause anything for an address that no service can place', function () {
    Http::fake(['*' => Http::sequence()
        ->push(['status' => 'fail', 'message' => 'reserved range'])->push([])->push('', 404)->push([])
        ->push(['status' => 'success', 'country' => 'Germany', 'city' => 'Berlin'])]);

    expect(CountryAnalyticsService::locate('81.2.69.1'))->toBe(['location_country' => null, 'location_city' => null])
        ->and(CountryAnalyticsService::locate('81.2.69.2'))->toBe(['location_country' => 'Germany', 'location_city' => 'Berlin']);
});

it('lets one visitor try again after the pause and returns to normal when the service answers', function () {
    $germany = ['location_country' => 'Germany', 'location_city' => 'Berlin'];
    $down = true;
    $meanwhile = null;

    Http::fake(['*' => function () use (&$down, &$meanwhile) {
        if ($down) {
            return Http::response('', 503);
        }

        // Another worker arrives while the first one after the pause is still waiting for its answer.
        if ($meanwhile === null) {
            $meanwhile = [];
            $meanwhile = CountryAnalyticsService::locate('81.2.69.3');
        }

        return Http::response(['country' => 'Germany', 'city' => 'Berlin', 'country_name' => 'Germany', 'city_name' => 'Berlin']);
    }]);

    CountryAnalyticsService::locate('81.2.69.1');
    Http::assertSentCount(4);

    $down = false;
    $this->travel(61)->seconds();

    expect(CountryAnalyticsService::locate('81.2.69.2'))->toBe($germany)
        ->and($meanwhile)->toBe($germany)
        ->and(CountryAnalyticsService::locate('81.2.69.4'))->toBe($germany);

    // The main service got one try; the visitor in between went to the next one instead of joining it.
    expect(Http::recorded(fn ($request) => str_contains($request->url(), 'ip-api.com')))->toHaveCount(3);
});
