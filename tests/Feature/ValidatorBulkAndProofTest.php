<?php

use App\Livewire\ViesValidatorPage;
use App\Models\Country;
use App\Services\ViesValidationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();

    Country::factory()->create(['name' => 'Lithuania', 'slug' => 'lithuania', 'iso_code' => 'LT', 'standard_rate' => 21]);
    Country::factory()->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE', 'standard_rate' => 19]);
});

it('checks a pasted list and reports each line in order', function () {
    Http::fake(['ec.europa.eu/*' => fn (Request $request) => Http::response($request['countryCode'] === 'LT'
        ? ['valid' => true, 'name' => 'UAB "BusinessPress"', 'address' => 'Kaunas']
        : ['valid' => false, 'name' => '---', 'address' => '---'])]);

    Livewire::test(ViesValidatorPage::class)
        ->set('bulk_input', "lt 100019070512\nDE-123.456.789; XX12345\nDE1\n100019070512")
        ->call('validateBulk')
        ->assertSet('mode', 'bulk')
        ->assertSet('bulkResults', [
            ['number' => 'LT100019070512', 'status' => 'valid', 'name' => 'UAB "BusinessPress"'],
            ['number' => 'DE123456789', 'status' => 'invalid', 'name' => null],
            ['status' => 'prefix', 'number' => 'XX12345', 'name' => null],
            ['status' => 'format', 'number' => 'DE1', 'name' => null],
            ['status' => 'prefix', 'number' => '100019070512', 'name' => null],
        ])
        ->assertSeeHtml('data-bulk-results')
        ->assertSee('Valid: 1 of 5')
        ->assertSee('No country prefix')
        ->assertSee('Wrong format')
        ->assertSee('Download CSV');

    Http::assertSentCount(2);
});

it('checks at most ten numbers and says when the list was cut', function () {
    Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => 'Example', 'address' => 'Example'])]);

    $numbers = collect(range(1, 12))->map(fn (int $i) => 'DE'.str_pad((string) $i, 9, '0', STR_PAD_LEFT))->implode("\n");

    $component = Livewire::test(ViesValidatorPage::class)
        ->set('bulk_input', $numbers)
        ->call('validateBulk')
        ->assertSet('bulkTruncated', true)
        ->assertSee('Only the first 10 numbers were checked.');

    expect($component->get('bulkResults'))->toHaveCount(ViesValidatorPage::BULK_LIMIT);
    Http::assertSentCount(ViesValidatorPage::BULK_LIMIT);
});

it('asks for at least one number and keeps bulk checks inside the lookup limit', function () {
    Http::fake();

    Livewire::test(ViesValidatorPage::class)
        ->set('bulk_input', " \n ; ")
        ->call('validateBulk')
        ->assertHasErrors('bulk_input');

    foreach (range(1, 15) as $attempt) {
        RateLimiter::hit('vies-page:127.0.0.1', 60);
    }

    Livewire::test(ViesValidatorPage::class)
        ->set('bulk_input', collect(range(1, 6))->map(fn (int $i) => 'DE12345678'.$i)->implode("\n"))
        ->call('validateBulk')
        ->assertSet('bulkResults', null)
        ->assertSee('Too many lookups');

    Http::assertNothingSent();
});

it('sends the requester to VIES and shows the consultation number', function () {
    Http::fake(['ec.europa.eu/*' => Http::response(['valid' => true, 'name' => 'Example GmbH', 'address' => 'Berlin', 'requestIdentifier' => 'WAPIAAAAaKOV9QOC'])]);

    Livewire::test(ViesValidatorPage::class)
        ->set('vat_number', 'DE123456789')
        ->set('requester_number', 'lt 100019070512')
        ->call('validateVat')
        ->assertHasNoErrors()
        ->assertSet('result.request_identifier', 'WAPIAAAAaKOV9QOC')
        ->assertSet('result.requester', 'LT100019070512')
        ->assertSeeHtml('data-consultation-number')
        ->assertSee('Requested by')
        ->assertSee('Print proof');

    Http::assertSent(fn (Request $request) => $request['countryCode'] === 'DE'
        && $request['vatNumber'] === '123456789'
        && $request['requesterMemberStateCode'] === 'LT'
        && $request['requesterNumber'] === '100019070512');
});

it('asks VIES again for every consultation number and keeps it out of the shared cache', function () {
    Http::fake(['ec.europa.eu/*' => Http::sequence()
        ->push(['valid' => true, 'name' => 'Example GmbH', 'address' => 'Berlin', 'requestIdentifier' => 'WAPIFIRST'])
        ->push(['valid' => true, 'name' => 'Example GmbH', 'address' => 'Berlin', 'requestIdentifier' => 'WAPISECOND'])]);

    $service = app(ViesValidationService::class);
    $requester = ['country_code' => 'LT', 'vat_number' => '100019070512'];

    expect($service->validate('DE', '123456789', requester: $requester)['request_identifier'])->toBe('WAPIFIRST')
        ->and($service->validate('DE', '123456789', requester: $requester)['request_identifier'])->toBe('WAPISECOND');

    $shared = $service->validate('DE', '123456789');

    expect($shared['source'])->toBe('cache')
        ->and($shared['request_identifier'])->toBeNull();

    Http::assertSentCount(2);
});

it('rejects a malformed requester before calling VIES and explains one that VIES refuses', function () {
    Http::fake(['ec.europa.eu/*' => Http::response(['actionSucceed' => false, 'errorWrappers' => [['error' => 'INVALID_REQUESTER_INFO']]])]);

    Livewire::test(ViesValidatorPage::class)
        ->set('vat_number', 'DE123456789')
        ->set('requester_number', '100019070512')
        ->call('validateVat')
        ->assertHasErrors('requester_number')
        ->assertSet('requesterOpen', true)
        ->assertSet('result', null);

    Http::assertNothingSent();

    Livewire::test(ViesValidatorPage::class)
        ->set('vat_number', 'DE123456789')
        ->set('requester_number', 'LT000000000')
        ->call('validateVat')
        ->assertHasErrors('requester_number')
        ->assertSee('VIES did not accept your VAT number')
        ->assertSet('result', null);
});
