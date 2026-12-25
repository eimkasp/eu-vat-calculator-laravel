<?php

use App\Livewire\ViesValidatorPage;
use App\Models\Country;
use App\Services\ViesValidationService;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\Promise;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(fn () => Cache::flush());

/**
 * A VIES whose answers stay open until the client waits for them, so the requests in flight can be counted. It
 * refuses what is over its limit, the way VIES does. A middleware, because Http::fake() settles every answer at once.
 */
function fakeOpenVies(int $limit = PHP_INT_MAX): object
{
    $vies = (object) ['asked' => 0, 'open' => 0, 'peak' => 0];
    $answer = fn (array $body) => new Response(200, ['Content-Type' => 'application/json'], json_encode($body));

    Http::globalMiddleware(fn () => function () use ($vies, $limit, $answer) {
        $vies->asked++;

        if ($vies->open >= $limit) {
            return Create::promiseFor($answer(['actionSucceed' => false, 'errorWrappers' => [['error' => 'MS_MAX_CONCURRENT_REQ']]]));
        }

        $vies->peak = max($vies->peak, ++$vies->open);

        return $promise = new Promise(function () use (&$promise, $vies, $answer) {
            $vies->open--;
            $promise->resolve($answer(['valid' => true, 'name' => 'Example', 'address' => 'Example']));
        });
    });

    return $vies;
}

function germanNumbers(int $count): array
{
    return array_map(fn (int $i) => ['country_code' => 'DE', 'vat_number' => '10000000'.$i], range(0, $count - 1));
}

it('asks VIES for every number of a list at once', function () {
    Country::factory()->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE', 'standard_rate' => 19]);
    $vies = fakeOpenVies();
    $numbers = array_map(fn (array $check) => 'DE'.$check['vat_number'], germanNumbers(10));

    $page = Livewire::test(ViesValidatorPage::class)->set('bulk_input', implode("\n", $numbers))->call('validateBulk');

    expect($vies->peak)->toBe(10)
        ->and(array_column($page->get('bulkResults'), 'number'))->toBe($numbers)
        ->and(array_unique(array_column($page->get('bulkResults'), 'status')))->toBe(['valid']);
});

it('asks again, one at a time, for the numbers VIES refused because of the others', function () {
    $vies = fakeOpenVies(limit: 2);

    $data = $this->postJson('/api/vat/validation/batch', ['validations' => germanNumbers(5)])->assertOk()->json('data');

    expect(array_column($data, 'vat_number'))->toBe(array_column(germanNumbers(5), 'vat_number'))
        ->and(array_unique(array_column($data, 'source')))->toBe(['vies_api'])
        ->and($vies->peak)->toBe(2)
        ->and($vies->asked)->toBe(5 + 3);
});

it('does not ask again where another try cannot help', function (array|string $second, array $codes, int $sent) {
    $asked = [];

    Http::fake(['ec.europa.eu/*' => function (Request $request) use (&$asked, $second) {
        $number = $request['countryCode'].$request['vatNumber'];
        $asked[$number] = ($asked[$number] ?? 0) + 1;
        $code = $number === 'DE100000000' ? 'MS_UNAVAILABLE' : 'GLOBAL_MAX_CONCURRENT_REQ_TIME';

        return match (true) {
            $asked[$number] === 1 => Http::response(['actionSucceed' => false, 'errorWrappers' => [['error' => $code]]]),
            $second === 'no answer' => Http::failedConnection(),
            default => Http::response($second),
        };
    }]);

    $results = app(ViesValidationService::class)->validateMany([
        ...germanNumbers(2),
        ['country_code' => 'FR', 'vat_number' => '12345678901'],
        ['country_code' => 'LT', 'vat_number' => '100019070512'],
    ]);

    expect(array_map(fn (array $result) => $result['error_code'] ?? $result['source'], $results))->toBe($codes)
        ->and(array_sum($asked))->toBe($sent);
})->with([
    'the member state is down' => [['valid' => true], ['MS_UNAVAILABLE', 'GLOBAL_MAX_CONCURRENT_REQ_TIME', 'vies_api', 'vies_api'], 6],
    'VIES stopped answering' => ['no answer', ['MS_UNAVAILABLE', 'GLOBAL_MAX_CONCURRENT_REQ_TIME', 'SERVICE_UNAVAILABLE', 'GLOBAL_MAX_CONCURRENT_REQ_TIME'], 5],
]);

it('answers each number of a list on its own, also when one is there twice or cannot be sent', function () {
    $asked = [];

    Http::fake(['ec.europa.eu/*' => function (Request $request) use (&$asked) {
        $asked[] = $request['countryCode'].$request['vatNumber'];

        return $request['countryCode'] === 'FR'
            ? Http::failedConnection()
            : Http::response(['valid' => true, 'name' => 'Example', 'address' => 'Example']);
    }]);

    $data = $this->post('/api/vat/validation/batch', ['validations' => [
        ['country_code' => 'DE', 'vat_number' => '100000000'],
        ['country_code' => 'FR', 'vat_number' => '12345678901'],
        ['country_code' => 'DE', 'vat_number' => "\xFF\xFE\xFF\xFE\xFF\xFE"],
        ['country_code' => 'DE', 'vat_number' => 'DE 100 000 000', 'company_name' => 'example'],
        ['country_code' => 'DE', 'vat_number' => '0100000000'],
    ]])->assertOk()->json('data');

    expect(array_column($data, 'source'))->toBe(['vies_api', 'error', 'error', 'cache', 'vies_api'])
        ->and($data[3]['confidence'])->toBe(70)
        ->and($asked)->toBe(['DE100000000', 'FR12345678901', 'DE0100000000']);
});
