<?php

use App\Livewire\HeroCalculator;
use App\Models\Country;
use App\Models\VatRate;
use App\Models\VatRateChange;
use App\Support\Vat\HistoryCorrections;
use App\Support\Vat\StandardRateHistory;
use Carbon\CarbonImmutable;
use Database\Seeders\VatRateSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-21 10:00:00');
    Cache::flush();

    foreach (['DE' => ['Germany', 19, 7], 'HR' => ['Croatia', 25, 13], 'LU' => ['Luxembourg', 17, 8], 'IE' => ['Ireland', 23, 13.5], 'IS' => ['Iceland', 24, 11]] as $iso => [$name, $standard, $reduced]) {
        Country::factory()->withRates($standard, $reduced)->create(['name' => $name, 'slug' => strtolower($name), 'iso_code' => $iso, 'currency_code' => 'EUR']);
    }

    $this->seed(VatRateSeeder::class);
});

/**
 * @return ?array{0: float, 1: ?string, 2: ?string}
 */
function standardRateOn(string $iso, string $date): ?array
{
    $period = StandardRateHistory::on(Country::query()->where('iso_code', $iso)->firstOrFail(), CarbonImmutable::parse($date));

    return $period ? [$period['rate'], $period['from']?->toDateString(), $period['to']?->toDateString()] : null;
}

it('knows the standard rate on any recorded day', function (string $iso, string $date, ?array $expected) {
    expect(standardRateOn($iso, $date))->toBe($expected);
})->with([
    'the day before the German cut' => ['DE', '2020-06-30', [19.0, '2007-01-01', '2020-06-30']],
    'its first day' => ['DE', '2020-07-01', [16.0, '2020-07-01', '2020-12-31']],
    'its last day' => ['DE', '2020-12-31', [16.0, '2020-07-01', '2020-12-31']],
    'the day after' => ['DE', '2021-01-01', [19.0, '2021-01-01', null]],
    'today' => ['DE', '2026-12-21', [19.0, '2021-01-01', null]],
    'a period the dataset splits in two' => ['HR', '2022-12-31', [25.0, '2012-03-01', null]],
    'a period the dataset ends on its last day' => ['LU', '2023-12-31', [16.0, '2023-01-01', '2023-12-31']],
    'before VAT existed' => ['DE', '1960-01-01', null],
    'more than a year ahead' => ['DE', '2028-01-01', null],
    'no history, in the past' => ['IS', '2020-01-01', null],
    'no history, today' => ['IS', '2026-12-21', [24.0, null, null]],
]);

it('adds the Irish cut that the dataset leaves out, once', function () {
    HistoryCorrections::apply();
    $this->seed(VatRateSeeder::class);

    expect(standardRateOn('IE', '2020-08-31'))->toBe([23.0, '2012-01-01', '2020-08-31'])
        ->and(standardRateOn('IE', '2020-09-01'))->toBe([21.0, '2020-09-01', '2021-02-28'])
        ->and(standardRateOn('IE', '2021-03-01'))->toBe([23.0, '2021-03-01', null])
        ->and(VatRate::query()->whereDate('effective_from', '>=', '2020-09-01')->whereRelation('country', 'iso_code', 'IE')->count())->toBe(2);
});

it('includes a confirmed change of the whole standard rate, and leaves out one that covers some goods', function () {
    $country = Country::query()->where('iso_code', 'DE')->firstOrFail();
    $change = ['country_id' => $country->id, 'rate_type' => 'standard', 'old_rate' => 19, 'source' => 'test'];
    VatRateChange::create($change + ['new_rate' => 7, 'change_date' => '2027-02-01', 'category' => 'food']);
    VatRateChange::create($change + ['new_rate' => 21, 'change_date' => '2027-07-01']);

    expect(standardRateOn('DE', '2027-06-30'))->toBe([19.0, '2021-01-01', '2027-06-30'])
        ->and(standardRateOn('DE', '2027-07-01'))->toBe([21.0, '2027-07-01', null]);
});

it('uses the country\'s own rate for today when the history lags behind', function () {
    Country::query()->where('iso_code', 'DE')->update(['standard_rate' => 20]);

    expect(standardRateOn('DE', '2026-12-21'))->toBe([20.0, null, null])
        ->and(standardRateOn('DE', '2020-10-01')[0])->toBe(16.0);
});

it('calculates at the rate of a day through the API', function () {
    $this->getJson('/api/v1/calculate?amount=100&country=DE&date=2020-10-01')
        ->assertOk()
        ->assertJsonPath('data.rate', 16)
        ->assertJsonPath('data.gross', 116)
        ->assertJsonPath('data.date', '2020-10-01')
        ->assertJsonPath('data.rate_from', '2020-07-01')
        ->assertJsonPath('data.rate_to', '2020-12-31');

    $this->getJson('/api/v1/calculate?amount=100&country=DE')->assertOk()->assertJsonPath('data.rate', 19)->assertJsonMissingPath('data.date');
    $this->getJson('/api/v1/calculate?amount=100&country=DE&rate_type=reduced&date=2020-10-01')->assertUnprocessable();
    $this->getJson('/api/v1/calculate?amount=100&country=DE&date=1960-01-01')->assertUnprocessable();
    $this->getJson('/api/v1/calculate?amount=100&country=DE&date=2020-13-01')->assertUnprocessable();
    $this->getJson('/api/v1/calculate?amount=100&country=DE&date=2030-01-01')->assertUnprocessable();
});

it('lists a country\'s standard rates with their dates', function () {
    $this->getJson('/api/v1/countries/de/history')
        ->assertOk()
        ->assertJsonPath('data.iso_code', 'DE')
        ->assertJsonPath('data.periods.0', ['rate' => 19, 'from' => '2021-01-01', 'to' => null])
        ->assertJsonPath('data.periods.1', ['rate' => 16, 'from' => '2020-07-01', 'to' => '2020-12-31']);

    $this->getJson('/api/v1/countries/atlantis/history')->assertNotFound();
});

it('answers a date in the MCP server', function () {
    $call = fn (array $arguments, string $tool = 'calculate_vat') => $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]])->assertOk()->json('result');

    expect($call(['amount' => 100, 'country' => 'Germany', 'date' => '2020-10-01'])['structuredContent'])
        ->toMatchArray(['rate_percent' => 16, 'gross_amount' => 116, 'rate_from' => '2020-07-01', 'rate_to' => '2020-12-31'])
        ->and($call(['amount' => 100, 'country' => 'Germany', 'date' => 'last year'])['isError'])->toBeTrue()
        ->and($call(['amount' => 100, 'country' => 'Germany', 'date' => '2020-10-01', 'rate_type' => 'reduced'])['isError'])->toBeTrue()
        ->and($call(['amount' => 100, 'country' => 'Iceland', 'date' => '2020-10-01'])['isError'])->toBeTrue()
        ->and($call(['country' => 'Germany'], 'get_country_vat_rate')['structuredContent']['standard_rate_history'][1])->toBe(['rate' => 16, 'from' => '2020-07-01', 'to' => '2020-12-31']);
});

it('keeps the chosen day when the calculator changes country', function () {
    Livewire::test(HeroCalculator::class, ['initialCountry' => 'germany', 'initialDate' => '2020-10-01'])
        ->assertSet('dated', ['date' => '2020-10-01', 'rate' => 16.0, 'period' => '1 July 2020 – 31 December 2020'])
        ->assertViewHas('calculation', fn ($calculation) => $calculation->gross === 116.0)
        ->call('selectCountry', 'ireland', '2020-10-01')
        ->assertSet('dated.rate', 21.0)
        ->call('rateOn', '2026-12-21')
        ->assertSet('dated.period', 'In force since 1 March 2021')
        ->call('selectCountry', 'iceland', '2020-10-01')
        ->assertSet('dated', ['date' => '2020-10-01', 'rate' => null, 'period' => 'No standard rate is on record for this date.'])
        ->assertViewHas('calculation', fn ($calculation) => $calculation->gross === 124.0)
        ->call('selectCountry', 'germany')
        ->assertSet('dated', null);
});

it('opens the calculator on a day from the address', function () {
    $this->get('/vat-calculator/germany?amount=100&date=2020-10-01')->assertOk()->assertSee('€116.00');
    $this->get('/vat-calculator/germany?amount=100&date=nonsense')->assertOk()->assertSee('€119.00');
});

it('says since when the current rate applies, across a period the dataset splits', function () {
    $since = fn (string $iso) => Country::query()->where('iso_code', $iso)->firstOrFail()->standardRateSince();

    expect([$since('HR')['since']->toDateString(), $since('HR')['previous']])->toBe(['2012-03-01', 23.0])
        ->and([$since('IE')['since']->toDateString(), $since('IE')['previous']])->toBe(['2021-03-01', 21.0])
        ->and($since('IS'))->toBeNull();
});

it('gives the new rate from the first hour of a recorded change', function () {
    $country = Country::where('slug', 'germany')->firstOrFail();
    $this->travelTo('2027-01-01 01:00:00');

    // The synced dataset lists the change; the country's own rate follows in the nightly check.
    VatRate::create(['country_id' => $country->id, 'type' => 'standard', 'rate' => 21, 'effective_from' => '2027-01-01', 'source' => 'test']);

    expect(StandardRateHistory::on($country->fresh(), now())['rate'])->toBe(21.0)
        ->and(StandardRateHistory::on($country->fresh(), now()->addMonths(3))['rate'])->toBe(21.0)
        ->and(collect(StandardRateHistory::toArray($country->fresh()))->firstWhere('from', '2027-01-01'))->toBe(['rate' => 21.0, 'from' => '2027-01-01', 'to' => null]);
});

it('keeps a confirmed change in the history after its day', function () {
    $country = Country::where('slug', 'germany')->firstOrFail();
    VatRateChange::create(['country_id' => $country->id, 'rate_type' => 'standard', 'old_rate' => 19, 'new_rate' => 21, 'change_date' => '2027-01-01', 'change_direction' => 'increase']);

    foreach (['2027-01-01', '2027-01-10'] as $today) {
        $this->travelTo($today);

        expect(StandardRateHistory::on($country->fresh(), now())['rate'])->toBe(21.0)
            ->and(StandardRateHistory::on($country->fresh(), now()->parse('2026-12-31'))['rate'])->toBe(19.0);
    }

    $country->update(['standard_rate' => 21]);

    expect(StandardRateHistory::on($country->fresh(), now()->parse('2027-01-05')))->rate->toBe(21.0)->to->toBeNull();
});

it('changes no row when the history is imported again', function () {
    $this->seed(VatRateSeeder::class);
    $before = VatRate::query()->orderBy('id')->pluck('updated_at', 'id')->map->toIso8601String();
    $this->travel(1)->week();
    $this->seed(VatRateSeeder::class);

    expect(VatRate::query()->orderBy('id')->pluck('updated_at', 'id')->map->toIso8601String()->all())->toBe($before->all());
});

it('reads the history without a date object for every row', function () {
    $country = Country::query()->with(['vatRates', 'vatRateChanges'])->where('iso_code', 'DE')->firstOrFail();
    $dates = 0;
    Date::useCallable(function ($date) use (&$dates) {
        $dates++;

        return $date;
    });

    try {
        $periods = StandardRateHistory::toArray($country);
        $period = StandardRateHistory::on($country, CarbonImmutable::parse('2020-10-01'));
    } finally {
        Date::useDefault();
    }

    expect($dates)->toBe(0)
        ->and($periods[1])->toBe(['rate' => 16.0, 'from' => '2020-07-01', 'to' => '2020-12-31'])
        ->and($period['from'])->toBeInstanceOf(CarbonImmutable::class);
});

it('reads a day stored with or without a time', function () {
    $periods = fn () => StandardRateHistory::toArray(Country::query()->where('iso_code', 'DE')->firstOrFail());
    $before = $periods();

    // MySQL returns a date column as 2020-07-01; SQLite keeps the time the model wrote.
    DB::table('vat_rates')->update(['effective_from' => DB::raw('substr(effective_from, 1, 10)'), 'effective_to' => DB::raw('substr(effective_to, 1, 10)')]);

    expect(DB::table('vat_rates')->value('effective_from'))->toHaveLength(10)
        ->and($periods())->toBe($before);
});

it('refuses a date it cannot use instead of answering with the rate of today', function (string $date) {
    $this->getJson('/api/v1/calculate?amount=100&country=DE&date='.$date)->assertStatus(422);
})->with(['0000-01-01', '1899-12-31', '2020-02-30', '']);

it('lets a rate in the address win over a date', function () {
    Livewire::test(HeroCalculator::class, ['initialCountry' => 'germany', 'initialRate' => '7', 'initialDate' => '2020-10-01'])
        ->assertSet('selectedRate', 7.0)
        ->assertSet('dated', null);
});

it('leaves the date out of embedded calculators, whose height is fixed', function () {
    $this->get('/public/embed/germany')->assertOk()->assertDontSee('data-rate-on-date', false);
});
