<?php

use App\Models\Country;
use App\Models\RateReport;
use App\Models\User;
use App\Services\Tedb\TedbClient;
use App\Services\Tedb\TedbUnavailable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * An answer of the Commission's service in its own shape. Each line is [member state, rate type, value, category].
 *
 * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $lines
 */
function tedbAnswer(array $lines): string
{
    $rows = implode('', array_map(fn (array $line) => '<vatRateResults><memberState>'.$line[0].'</memberState>'
        .'<type>'.($line[1] === 'DEFAULT' ? 'STANDARD' : 'REDUCED').'</type>'
        .'<rate><type>'.$line[1].'</type><value>'.$line[2].'</value></rate><situationOn>2026-07-01+02:00</situationOn>'
        .(isset($line[3]) ? '<cnCodes><code><value>0405 10</value><description>Butter</description></code></cnCodes><category><identifier>'.$line[3].'</identifier><description>About '.$line[3].'</description></category><comment>Butter &amp; more</comment>' : '')
        .'</vatRateResults>', $lines));

    return '<env:Envelope xmlns:env="http://schemas.xmlsoap.org/soap/envelope/"><env:Header/><env:Body>'
        .'<ns0:retrieveVatRatesRespMsg xmlns="urn:ec.europa.eu:taxud:tedb:services:v1:IVatRetrievalService:types" xmlns:ns0="urn:ec.europa.eu:taxud:tedb:services:v1:IVatRetrievalService">'
        .'<additionalInformation/>'.$rows.'</ns0:retrieveVatRatesRespMsg></env:Body></env:Envelope>';
}

function checkedCountry(string $iso, array $rates): Country
{
    return Country::factory()->create(array_merge([
        'name' => 'Country '.$iso,
        'slug' => 'country-'.strtolower($iso),
        'iso_code' => $iso,
        'reduced_rate' => null,
        'super_reduced_rate' => null,
        'parking_rate' => null,
    ], $rates));
}

const GREEK_RATES = [
    ['EL', 'DEFAULT', '24.0'],
    ['EL', 'REDUCED_RATE', '6.0', 'PHARMACEUTICAL_PRODUCTS'],
    ['EL', 'REDUCED_RATE', '13.0', 'FOODSTUFFS'],
    ['EL', 'PARKING_RATE', '13.0', 'NEW_PARKING_RATE'],
    ['EL', 'SUPER_REDUCED_RATE', '4.0', 'EXEMPTION_SUPERREDUCED'],
    ['EL', 'REDUCED_RATE', '17.0', 'REGION'],
    ['EL', 'EXEMPTED', '0.0', 'FOODSTUFFS'],
];

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    $this->travelTo('2026-12-21 05:15:00');
    $this->greece = checkedCountry('GR', ['standard_rate' => 24, 'reduced_rate' => '6 / 13', 'super_reduced_rate' => 4]);
});

it('asks for the member states on one date and reads the lines of the answer', function () {
    Http::fake(['*' => Http::response(tedbAnswer(GREEK_RATES))]);

    $rates = app(TedbClient::class)->rates(['GR', 'DE'], today());

    expect($rates)->toHaveCount(7)
        ->and($rates[0]->country)->toBe('GR')
        ->and($rates[0]->type)->toBe('standard')
        ->and($rates[0]->rate)->toBe(24.0)
        ->and($rates[0]->category)->toBeNull()
        ->and($rates[0]->cnCodes)->toBe([])
        ->and($rates[2]->category)->toBe('FOODSTUFFS')
        ->and($rates[2]->comment)->toBe('Butter & more')
        ->and($rates[2]->recordedOn)->toBe('2026-07-01')
        ->and($rates[2]->cnCodes)->toBe(['0405 10'])
        ->and($rates[5]->isRegional())->toBeTrue()
        ->and($rates[6]->type)->toBe('exempt');

    Http::assertSent(fn (Request $request) => str_contains($request->body(), '<t:isoCode>EL</t:isoCode><t:isoCode>DE</t:isoCode>')
        && str_contains($request->body(), '<t:situationOn>2026-12-21</t:situationOn>')
        && $request->hasHeader('SOAPAction'));
});

it('turns an answer it cannot use into one kind of error', function (string $body, int $status) {
    Http::fake(['*' => Http::response($body, $status)]);

    app(TedbClient::class)->rates(['GR'], today());
})->with([
    'server error' => ['oops', 500],
    'web page' => ['<html><body>Maintenance', 200],
    'no rates' => ['<a/>', 200],
])->throws(TedbUnavailable::class);

it('marks a country as checked when its rates match, without counting that as a change', function () {
    $updated = $this->greece->updated_at;
    $this->travel(1)->hour();
    Http::fake(['*' => Http::response(tedbAnswer(GREEK_RATES))]);

    $this->artisan('vat:check-commission')->expectsOutputToContain('All 1 member states checked match')->assertSuccessful();

    $this->greece->refresh();

    expect(RateReport::count())->toBe(0)
        ->and($this->greece->last_verified_at->toDateTimeString())->toBe(now()->toDateTimeString())
        ->and($this->greece->updated_at->equalTo($updated))->toBeTrue();
});

it('files one report for each difference and never changes a rate', function () {
    checkedCountry('LT', ['standard_rate' => 21, 'reduced_rate' => '5 / 9']);
    checkedCountry('MT', ['standard_rate' => 18, 'reduced_rate' => '5 / 7']);
    checkedCountry('IE', ['standard_rate' => 23, 'reduced_rate' => '9 / 13.5', 'super_reduced_rate' => 4.8]);
    checkedCountry('ES', ['standard_rate' => 10, 'reduced_rate' => '10', 'super_reduced_rate' => 4]);

    Http::fake(['*' => Http::response(tedbAnswer([
        ...GREEK_RATES,
        ['LT', 'DEFAULT', '21.0'], ['LT', 'REDUCED_RATE', '5.0', 'BOOKS'], ['LT', 'REDUCED_RATE', '12.0', 'ACCOMMODATION'],
        ['MT', 'DEFAULT', '18.0'], ['MT', 'REDUCED_RATE', '5.0', 'BOOKS'], ['MT', 'REDUCED_RATE', '7.0', 'ACCOMMODATION'], ['MT', 'PARKING_RATE', '12.0', 'NEW_PARKING_RATE'],
        ['IE', 'DEFAULT', '23.0'], ['IE', 'REDUCED_RATE', '9.0', 'BOOKS'], ['IE', 'REDUCED_RATE', '13.5', 'ACCOMMODATION'],
        ['ES', 'DEFAULT', '7.0'], ['ES', 'DEFAULT', '21.0'], ['ES', 'REDUCED_RATE', '10.0', 'BOOKS'], ['ES', 'SUPER_REDUCED_RATE', '4.0', 'FOODSTUFFS'], ['ES', 'REDUCED_RATE', '2.0', 'TEMPORARY_EXEMPTION_RATE'],
    ]))]);

    $this->artisan('vat:check-commission')->assertSuccessful();
    $this->artisan('vat:check-commission')->assertSuccessful();

    $reports = RateReport::with('country')->get()->map(fn (RateReport $report) => [
        $report->country->iso_code, $report->origin, $report->rate_type, $report->shown_rate, $report->reported_rate, $report->status,
    ])->all();

    expect($reports)->toEqualCanonicalizing([
        ['LT', 'commission', 'reduced', '9.00', '12.00', 'new'],
        ['MT', 'commission', 'parking', null, '12.00', 'new'],
        ['IE', 'commission', 'super_reduced', '4.80', null, 'new'],
        ['ES', 'commission', 'standard', '10.00', '21.00', 'new'],
    ])
        ->and(Country::where('iso_code', 'LT')->value('reduced_rate'))->toBe('5 / 9')
        ->and(Country::where('iso_code', 'LT')->sole()->last_verified_at)->toBeNull()
        ->and($this->greece->refresh()->last_verified_at)->not->toBeNull();
});

it('closes a report once the rates agree and leaves a dismissed difference closed', function () {
    $lithuania = checkedCountry('LT', ['standard_rate' => 21, 'reduced_rate' => '5 / 9']);
    $visitor = RateReport::create(['country_id' => $lithuania->id, 'rate_type' => 'reduced', 'shown_rate' => 9, 'reported_rate' => 12]);
    Http::fake(['*' => Http::response(tedbAnswer([...GREEK_RATES, ['LT', 'DEFAULT', '21.0'], ['LT', 'REDUCED_RATE', '5.0', 'BOOKS'], ['LT', 'REDUCED_RATE', '12.0', 'ACCOMMODATION']]))]);
    $reports = fn () => RateReport::where('origin', RateReport::ORIGIN_COMMISSION);

    $this->artisan('vat:check-commission')->assertSuccessful();
    $lithuania->update(['reduced_rate' => '5 / 12']);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect($reports()->pluck('status')->all())->toBe([RateReport::STATUS_CORRECTED])
        ->and($lithuania->refresh()->last_verified_at)->not->toBeNull()
        ->and($visitor->refresh()->status)->toBe(RateReport::STATUS_NEW)
        ->and($visitor->origin)->toBe(RateReport::ORIGIN_VISITOR);

    $lithuania->update(['reduced_rate' => '5 / 9']);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect($reports()->pluck('status')->all())->toBe([RateReport::STATUS_CORRECTED, RateReport::STATUS_NEW]);

    $reports()->where('status', RateReport::STATUS_NEW)->update(['status' => RateReport::STATUS_DISMISSED]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect($reports()->count())->toBe(2)
        ->and($reports()->where('status', RateReport::STATUS_NEW)->exists())->toBeFalse();

    // Dismissed or not, the figures differ, so the country does not count as checked.
    DB::table('countries')->where('id', $lithuania->id)->update(['last_verified_at' => null]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect($lithuania->refresh()->last_verified_at)->toBeNull();
});

it('reports a rate that is coming with the date of the list and still counts today as checked', function () {
    $coming = GREEK_RATES;
    $coming[0] = ['EL', 'DEFAULT', '23.0'];

    Http::fake(fn (Request $request) => Http::response(tedbAnswer(str_contains($request->body(), '2027-02-19') ? $coming : GREEK_RATES)));

    $this->artisan('vat:check-commission')->assertSuccessful();

    $report = RateReport::sole();

    expect((float) $report->shown_rate)->toBe(24.0)
        ->and((float) $report->reported_rate)->toBe(23.0)
        ->and($report->listed_on->toDateString())->toBe('2027-02-19')
        ->and($this->greece->refresh()->last_verified_at)->not->toBeNull();

    // Dismissed because it is not in force yet, it comes back once it is.
    $report->update(['status' => RateReport::STATUS_DISMISSED]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect(RateReport::count())->toBe(1);

    $this->travelTo('2027-02-22 05:15:00');
    Http::swap(new Factory);
    Http::fake(['*' => Http::response(tedbAnswer($coming))]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect(RateReport::where('status', RateReport::STATUS_NEW)->sole()->listed_on->toDateString())->toBe('2027-02-22')
        ->and($this->greece->refresh()->last_verified_at->toDateString())->toBe('2026-12-21');
});

it('keeps a report about a coming rate open while there is no usable list for that date', function () {
    $ahead = tedbAnswer([['EL', 'DEFAULT', '23.0'], ...array_slice(GREEK_RATES, 1)]);
    Http::fake(function (Request $request) use (&$ahead) {
        return Http::response(str_contains($request->body(), '2027-02-19') ? $ahead : tedbAnswer(GREEK_RATES));
    });

    $this->artisan('vat:check-commission')->assertSuccessful();
    $this->artisan('vat:check-commission --ahead=0')->assertSuccessful();
    $ahead = tedbAnswer([['DE', 'DEFAULT', '19.0']]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect(RateReport::sole()->status)->toBe(RateReport::STATUS_NEW);

    $ahead = tedbAnswer(GREEK_RATES);
    $this->artisan('vat:check-commission')->assertSuccessful();

    expect(RateReport::sole()->status)->toBe(RateReport::STATUS_CORRECTED);
});

it('records the countries that answered and fails when some did not', function () {
    $malta = checkedCountry('MT', ['standard_rate' => 18]);
    Http::fake(['*' => Http::response(tedbAnswer(GREEK_RATES))]);

    $this->artisan('vat:check-commission')->expectsOutputToContain('not checked: Country MT')->assertFailed();

    expect($this->greece->refresh()->last_verified_at)->not->toBeNull()
        ->and($malta->refresh()->last_verified_at)->toBeNull();
});

it('drops the check date when a rate changes after the check', function () {
    Http::fake(['*' => Http::response(tedbAnswer(GREEK_RATES))]);
    $this->artisan('vat:check-commission')->assertSuccessful();

    $this->travel(2)->days();
    $this->greece->refresh()->update(['standard_rate' => 25]);

    $this->get('/vat-calculator/country-gr')->assertOk()->assertSee('Rates updated')->assertDontSee('Rates checked');
    $this->getJson('/api/v1/countries/GR')->assertJsonPath('data.last_checked', null);
});

it('changes nothing when the service fails, leaves a country out or disagrees everywhere', function () {
    Http::fakeSequence()
        ->push('down', 503)->push('down', 503)->push('down', 503)
        ->push(tedbAnswer([['DE', 'DEFAULT', '19.0']]));

    $this->artisan('vat:check-commission --ahead=0')->assertFailed();
    $this->artisan('vat:check-commission --ahead=0')->expectsOutputToContain('covers none')->assertFailed();

    $isoCodes = array_slice(array_values(array_diff(Country::EU_MEMBER_CODES, ['GR'])), 0, 10);
    foreach ($isoCodes as $iso) {
        checkedCountry($iso, ['standard_rate' => 20]);
    }
    Http::swap(new Factory);
    $wrong = tedbAnswer(array_map(fn (string $iso) => [$iso, 'DEFAULT', '1.0'], $isoCodes));
    $today = $wrong;
    Http::fake(function (Request $request) use (&$today, $wrong) {
        return Http::response(str_contains($request->body(), '2027-02-19') ? $wrong : $today);
    });

    $this->artisan('vat:check-commission')->expectsOutputToContain('not trusted')->assertFailed();

    expect(RateReport::count())->toBe(0)
        ->and(Country::whereNotNull('last_verified_at')->exists())->toBeFalse();

    // Only the list for the date ahead is wrong: today still counts.
    $today = tedbAnswer([...GREEK_RATES, ...array_map(fn (string $iso) => [$iso, 'DEFAULT', '20.0'], $isoCodes)]);
    $this->artisan('vat:check-commission')->expectsOutputToContain('so it is left out')->assertSuccessful();

    expect(RateReport::count())->toBe(0)
        ->and(Country::whereNull('last_verified_at')->exists())->toBeFalse();
});

it('only prints on a dry run', function () {
    Http::fake(['*' => Http::response(tedbAnswer([['EL', 'DEFAULT', '23.0'], ...array_slice(GREEK_RATES, 1)]))]);

    $this->artisan('vat:check-commission --dry-run')
        ->expectsOutputToContain('the site shows a standard rate of 24%, the Commission lists 23%')
        ->assertSuccessful();

    expect(RateReport::count())->toBe(0)
        ->and($this->greece->refresh()->last_verified_at)->toBeNull();
});

it('shows the day of the last check on the site, in the API, to MCP clients and in llms.txt', function () {
    $this->get('/vat-calculator/country-gr')->assertOk()->assertSee('Rates updated')->assertDontSee('Rates checked');
    $this->getJson('/api/v1/countries')->assertJsonPath('data.0.last_checked', null);

    $this->greece->forceFill(['last_verified_at' => '2026-12-21 05:15:00'])->save();
    cache()->flush();

    $this->get('/vat-calculator/country-gr')->assertOk()
        ->assertSee('Rates checked <time datetime="2026-12-21">21 Dec 2026</time>', false)
        ->assertDontSee('Rates updated');
    $this->get('/de/vat-calculator/country-gr')->assertOk()->assertSee('Sätze geprüft am');
    $this->getJson('/api/v1/countries/GR')->assertJsonPath('data.last_checked', '2026-12-21T05:15:00+00:00');
    $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_country_vat_rate', 'arguments' => ['country' => 'GR']]])
        ->assertJsonPath('result.structuredContent.last_checked', '2026-12-21T05:15:00+00:00');
    $this->get('/llms.txt')->assertSee("EU rates last checked against the Commission's database: 2026-12-21", false);
    $this->get('/llms-full.txt')->assertSee("EU rates last checked against the Commission's database: 2026-12-21", false);
});

it('gives no shared check date while one of the countries has none', function () {
    $this->greece->forceFill(['last_verified_at' => '2026-12-21 05:15:00'])->save();
    $germany = checkedCountry('DE', ['standard_rate' => 19]);
    $norway = checkedCountry('NO', ['standard_rate' => 25, 'is_eu_member' => false]);

    expect(Country::ratesCheckedAt([$this->greece, $germany]))->toBeNull()
        ->and(Country::ratesCheckedAt([$this->greece, $norway]))->toBeNull()
        ->and(Country::ratesCheckedAt([]))->toBeNull();

    DB::table('countries')->where('id', $germany->id)->update(['updated_at' => '2026-12-01', 'last_verified_at' => '2026-12-14 05:15:00']);
    $germany->refresh();

    expect(Country::ratesCheckedAt([$this->greece, $germany])->toDateString())->toBe('2026-12-14');
});

it('names the source of each report in the admin panel', function () {
    RateReport::create(['country_id' => $this->greece->id, 'origin' => RateReport::ORIGIN_COMMISSION, 'rate_type' => 'parking', 'shown_rate' => 13, 'reported_rate' => null, 'listed_on' => today()]);

    $this->actingAs(User::factory()->create(['email' => 'admin@vat.businesspress.io']))
        ->get('/admin/rate-reports')
        ->assertOk()
        ->assertSee('Commission check')
        ->assertSee('Not listed');
});
