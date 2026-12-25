<?php

namespace App\Services;

use App\Models\Country;
use Closure;
use GuzzleHttp\Promise\FulfilledPromise;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Psr\Http\Message\RequestInterface;
use RuntimeException;
use Stevebauman\Location\Drivers\HttpDriver;
use Stevebauman\Location\Facades\Location;
use Throwable;

use function Illuminate\Support\defer;

class CountryAnalyticsService
{
    /**
     * Records an interaction after the response has been sent, so the IP geolocation
     * lookup never delays page rendering.
     */
    public function trackView(Country $country, Request $request, string $type = 'view', array $metadata = []): void
    {
        $ip = $request->ip();
        $attributes = [
            'type' => $type,
            'ip_address' => $ip,
            'user_agent' => $request->userAgent(),
            'referer' => $request->header('referer'),
            'amount' => $metadata['amount'] ?? null,
            'rate_used' => $metadata['rate_used'] ?? null,
            'meta_data' => $metadata !== [] ? $metadata : null,
        ];

        defer(fn () => $country->analytics()->create($attributes + self::locate($ip)));
    }

    /**
     * Looks an address up at most once a day (once an hour after a failed lookup), so repeat visits and every
     * calculation in a session reuse the first answer instead of calling the geolocation service again.
     *
     * @return array{location_country: ?string, location_city: ?string}
     */
    public static function locate(?string $ip): array
    {
        $unknown = ['location_country' => null, 'location_city' => null];

        if (! self::isPublicIp($ip)) {
            return $unknown;
        }

        $key = 'geoip:'.hash('sha256', $ip);
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        $asked = null;
        $guard = self::pauseFailingServices($asked);
        HttpDriver::resolveHttpBy(fn (PendingRequest $http) => $http->timeout(2)->withMiddleware($guard));

        $location = rescue(fn () => Location::get($ip), null, false);

        // Every service was paused, so nobody was asked about this address: its next visit may ask.
        if ($asked === false) {
            return $unknown;
        }

        $result = $location
            ? ['location_country' => $location->countryName ?: null, 'location_city' => $location->cityName ?: null]
            : $unknown;

        Cache::put($key, $result, $location ? now()->addDay() : now()->addHour());

        return $result;
    }

    /**
     * Leaves a geolocation service alone for a while after it refused or did not answer, so an outage holds one
     * worker once per pause instead of a worker for every new visitor. The lookup goes on with the next service.
     * A service that answers but cannot place the address has not failed.
     */
    private static function pauseFailingServices(?bool &$asked): Closure
    {
        return function (callable $next) use (&$asked) {
            return function (RequestInterface $request, array $options) use ($next, &$asked) {
                $failing = 'geoip:failing:'.$request->getUri()->getHost();
                $pause = $failing.':pause';
                $wasFailing = Cache::has($failing);

                // When the pause is over, add() lets one worker try and keeps the others out until it knows more.
                if ($wasFailing && ! Cache::add($pause, true, now()->addMinutes(5))) {
                    $asked ??= false;

                    throw new RuntimeException('This geolocation service is paused.');
                }

                $asked = true;
                $pauseFor = function (int $minutes) use ($failing, $pause) {
                    Cache::put($pause, true, now()->addMinutes($minutes));
                    Cache::put($failing, true, now()->addDay());
                };

                try {
                    $response = $next($request, $options)->wait();
                } catch (Throwable $exception) {
                    $pauseFor(5);

                    throw $exception;
                }

                if ($response->getStatusCode() >= 500 || in_array($response->getStatusCode(), [401, 403, 429], true)) {
                    $pauseFor(1); // The free limits are per minute, and a refusal is quick.
                } elseif ($wasFailing) {
                    Cache::forget($failing);
                }

                return new FulfilledPromise($response);
            };
        };
    }

    /**
     * Private and reserved addresses (local development, tests, proxies without forwarded headers) cannot be
     * located, so they never cost a request to the geolocation service.
     */
    public static function isPublicIp(?string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
