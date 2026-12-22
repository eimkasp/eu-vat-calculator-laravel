<?php

use App\Livewire\CrossBorderSale;
use App\Models\Country;
use App\Support\Vat\CrossBorderVat;
use Livewire\Livewire;

beforeEach(function () {
    foreach (['DE' => ['Germany', 19], 'FR' => ['France', 20], 'ES' => ['Spain', 21], 'BE' => ['Belgium', 21]] as $iso => [$name, $rate]) {
        Country::factory()->create(['name' => $name, 'slug' => strtolower($name), 'iso_code' => $iso, 'standard_rate' => $rate, 'currency_code' => 'EUR', 'is_eu_member' => true]);
    }

    Country::factory()->create(['name' => 'United Kingdom', 'slug' => 'united-kingdom', 'iso_code' => 'GB', 'standard_rate' => 20, 'is_eu_member' => false]);
});

function sale(?string $from, ?string $to, string $customer, string $supply, bool $over = false): CrossBorderVat
{
    $country = fn (?string $iso) => $iso ? Country::where('iso_code', $iso)->firstOrFail() : null;

    return CrossBorderVat::decide($country($from), $country($to), $customer === 'business', $supply, $over);
}

// The expected answers follow the articles of the VAT Directive named in the last column.
it('decides whose VAT applies', function (?string $from, ?string $to, string $customer, string $supply, bool $over, string $outcome, ?string $country, array $articles, ?string $scheme) {
    $answer = sale($from, $to, $customer, $supply, $over);

    expect($answer->outcome)->toBe($outcome)
        ->and($answer->country?->iso_code)->toBe($country)
        ->and($answer->articles)->toBe($articles)
        ->and($answer->scheme)->toBe($scheme);
})->with([
    'same country' => ['DE', 'DE', 'business', 'services', false, 'charge', 'DE', ['44'], null],
    'goods to an EU business' => ['DE', 'ES', 'business', 'goods', true, 'customer', 'ES', ['138', '200', '262'], null],
    'a service to an EU business' => ['DE', 'ES', 'business', 'services', false, 'customer', 'ES', ['44', '196', '262'], null],
    'a digital service to an EU business' => ['DE', 'ES', 'business', 'digital', true, 'customer', 'ES', ['44', '196', '262'], null],
    'goods to an EU consumer, small seller' => ['DE', 'ES', 'consumer', 'goods', false, 'charge', 'DE', ['32', '59c'], null],
    'goods to an EU consumer' => ['DE', 'ES', 'consumer', 'goods', true, 'charge', 'ES', ['33', '59c'], 'union'],
    'a digital service to an EU consumer, small seller' => ['DE', 'ES', 'consumer', 'digital', false, 'charge', 'DE', ['45', '59c'], null],
    'a digital service to an EU consumer' => ['DE', 'ES', 'consumer', 'digital', true, 'charge', 'ES', ['58', '59c'], 'union'],
    'another service to an EU consumer' => ['DE', 'ES', 'consumer', 'services', true, 'charge', 'DE', ['45'], null],
    'an export' => ['DE', 'GB', 'consumer', 'goods', true, 'none', null, ['146'], null],
    'a service to a business outside' => ['DE', null, 'business', 'services', false, 'none', null, ['44'], null],
    'a digital service to a consumer outside' => ['DE', null, 'consumer', 'digital', false, 'none', null, ['58'], null],
    'another service to a consumer outside' => ['DE', null, 'consumer', 'services', false, 'charge', 'DE', ['45', '59'], null],
    'an import by a business' => [null, 'FR', 'business', 'goods', false, 'import', 'FR', ['30', '60', '201'], null],
    'an import by a consumer' => ['GB', 'FR', 'consumer', 'goods', false, 'import', 'FR', ['33', '60'], 'import'],
    'a service from outside to a business' => [null, 'FR', 'business', 'digital', false, 'customer', 'FR', ['44', '196'], null],
    'a digital service from outside, any size' => [null, 'FR', 'consumer', 'digital', false, 'charge', 'FR', ['58'], 'non_union'],
    'another service from outside to a consumer' => [null, 'FR', 'consumer', 'services', false, 'none', null, ['45'], null],
    'nobody in the EU' => [null, 'GB', 'consumer', 'goods', false, 'none', null, [], null],
]);

it('has a reason for every case in every language', function () {
    foreach (config('translation.supported_languages') ? array_keys(config('translation.supported_languages')) : ['en', 'de'] as $locale) {
        foreach ([['DE', 'DE'], ['DE', 'ES'], ['DE', null], [null, 'ES'], [null, null]] as [$from, $to]) {
            foreach (['business', 'consumer'] as $customer) {
                foreach (CrossBorderVat::SUPPLIES as $supply) {
                    foreach ([true, false] as $over) {
                        expect(sale($from, $to, $customer, $supply, $over)->reason($locale))->not->toContain('ui.cross')->not->toContain(':limit')->not->toContain(':parcel');
                    }
                }
            }
        }
    }
});

it('gives the reverse charge wording of both countries', function () {
    expect(sale('DE', 'BE', 'business', 'services')->invoiceWording())->toBe([
        'de' => 'Steuerschuldnerschaft des Leistungsempfängers',
        'nl' => 'Btw verlegd',
        'fr' => 'Autoliquidation',
    ])->and(sale('DE', 'BE', 'consumer', 'services')->invoiceWording())->toBe([]);

    // National law, not the Directive's language versions, decides the words.
    expect(config('reverse-charge-wording.HR.hr'))->toBe('prijenos porezne obveze')
        ->and(config('reverse-charge-wording.SI.sl'))->toBe('Obrnjena davčna obveznost')
        ->and(config('reverse-charge-wording.PT.pt'))->toBe('IVA - autoliquidação');

    $members = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];
    expect(array_keys(config('reverse-charge-wording')))->toEqualCanonicalizing($members);
});

it('answers on the page and follows the form', function () {
    Livewire::withQueryParams(['from' => 'germany', 'to' => 'spain', 'sale' => 'digital', 'limit' => 'over', 'amount' => '200'])
        ->test(CrossBorderSale::class)
        ->assertSeeHtml('data-case="consumer_over"')
        ->assertSee('€42.00')
        ->assertSee('€242.00')
        ->call('choose', 'business', 'services')
        ->assertSeeHtml('data-case="service_to_business"')
        ->assertSee('inversión del sujeto pasivo')
        ->set('to', 'atlantis')
        ->assertSet('to', 'france')
        ->set('to', 'ES')
        ->assertSet('to', 'spain')
        ->set('to', 'united-kingdom')
        ->assertSet('to', CrossBorderVat::OUTSIDE)
        ->set('to', CrossBorderVat::OUTSIDE)
        ->assertSeeHtml('data-case="service_to_business_outside"');
});

it('warns about services tied to a place in every service case', function () {
    expect(sale('DE', 'DE', 'consumer', 'services')->hasServiceExceptions())->toBeTrue()
        ->and(sale(null, null, 'consumer', 'services')->hasServiceExceptions())->toBeTrue()
        ->and(sale('DE', 'ES', 'consumer', 'digital')->hasServiceExceptions())->toBeFalse();
});

it('keeps every answer in the Markdown version for AI agents', function () {
    $markdown = $this->get('/cross-border-vat', ['Accept' => 'text/markdown'])->assertOk()->getContent();

    expect(substr_count($markdown, 'Charge VAT'))->toBeGreaterThanOrEqual(3)
        ->and(substr_count($markdown, 'The customer declares the VAT'))->toBeGreaterThanOrEqual(3);
});

it('is indexed on its own address only', function () {
    $this->get('/cross-border-vat')->assertOk()->assertDontSee('noindex', false)->assertSee('hreflang="lt"', false);
    $this->get('/cross-border-vat?from=spain')->assertOk()->assertSee('noindex, follow', false)->assertSee('/cross-border-vat">', false);
    $this->get('/de/cross-border-vat')->assertOk()->assertSee('Welche MwSt. gilt für Ihren Verkauf?');
});

it('answers through the API', function () {
    $this->getJson('/api/v1/cross-border?from=de&to=Spain&customer=consumer&supply=goods&over_threshold=true&amount=100')
        ->assertOk()
        ->assertJsonPath('data.outcome', 'charge')
        ->assertJsonPath('data.vat_country.iso_code', 'ES')
        ->assertJsonPath('data.gross', 121)
        ->assertJsonPath('data.one_stop_shop', 'union');

    $this->getJson('/api/v1/cross-border?from=DE&to=non-eu&customer=business&supply=goods&amount=100')
        ->assertOk()
        ->assertJsonPath('data.seller_charges_vat', false)
        ->assertJsonPath('data.vat', null);

    foreach (['uk' => 'non-eu', 'Monaco' => 'FR'] as $query => $customer) {
        $this->getJson('/api/v1/cross-border?from=DE&over_threshold=True&amount=&customer=business&supply=goods&to='.$query)->assertOk()->assertJsonPath('data.customer', $customer);
    }

    $this->getJson('/api/v1/cross-border?from=DE&to=XX&customer=business&supply=goods')->assertNotFound();
    $this->getJson('/api/v1/cross-border?from=DE&to=ES&customer=someone&supply=goods')->assertUnprocessable();
});

it('answers through the MCP server', function () {
    $call = fn (array $arguments) => $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_vat_treatment', 'arguments' => $arguments]])->assertOk()->json('result');
    $sale = ['from' => 'Germany', 'to' => 'ES', 'customer' => 'consumer', 'supply' => 'digital'];

    expect($call($sale)['structuredContent'])->toMatchArray(['outcome' => 'charge', 'standard_rate' => 19, 'over_threshold' => false])
        ->and($call($sale + ['over_threshold' => true])['structuredContent']['standard_rate'])->toBe(21)
        ->and($call(['to' => 'Atlantis'] + $sale)['isError'])->toBeTrue()
        ->and($call(['over_threshold' => 'yes'] + $sale)['isError'])->toBeTrue();
});

it('leads to the return for sales the One Stop Shop reports', function () {
    $this->get('/cross-border-vat?from=germany&to=spain&sale=digital&limit=over')->assertOk()->assertSee('href="/oss-vat-return" class="app-link"', false);
    $this->get('/cross-border-vat?from=germany&to=spain&sale=digital&limit=under')->assertOk()->assertDontSee('href="/oss-vat-return" class="app-link"', false);
});
