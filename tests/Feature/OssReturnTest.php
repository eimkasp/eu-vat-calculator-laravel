<?php

use App\Models\Country;
use App\Models\VatRate;
use App\Models\VatRateChange;
use App\Support\Vat\OssReturn;
use App\Support\Vat\VatMode;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;

$fixture = json_decode(file_get_contents(__DIR__.'/../fixtures/oss-return.json'), true);

it('works out the return', function (array $case) use ($fixture) {
    $sales = array_map(fn (array $sale) => ['amount' => isset($sale['amount']) ? (float) $sale['amount'] : null, 'rate' => is_int($sale['rate'] ?? null) ? (float) $sale['rate'] : ($sale['rate'] ?? null)] + $sale, $case['sales']);

    expect(OssReturn::summarize($sales, $fixture['countries'], $case['quarter'], $case['home'], VatMode::fromInput($case['mode']), $case['exchange']))
        ->toEqual($case['expected']);
})->with(collect($fixture['cases'])->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all());

it('gets the same figures in the browser', function () {
    $result = Process::path(base_path())->run(['node', '--test', 'tests/js/oss.test.mjs']);

    expect($result->successful())->toBeTrue($result->output().$result->errorOutput());
});

it('knows each quarter and the day its return is due', function () {
    $this->travelTo('2026-12-22');

    expect(OssReturn::quarter('2026-Q4'))->toBe(['id' => '2026-Q4', 'from' => '2026-10-01', 'to' => '2026-12-31', 'due' => '2027-01-31'])
        ->and(OssReturn::quarter('2024-Q1')['due'])->toBe('2024-04-30')
        ->and(OssReturn::quarter('2021-Q2'))->toBeNull()
        ->and(OssReturn::quarter('2028-Q1'))->toBeNull()
        ->and(array_column(OssReturn::quarters(), 'id'))->toHaveCount(13)->toContain('2023-Q4')
        ->and(OssReturn::quarters()[1]['id'])->toBe('2026-Q3');
});

describe('with countries', function () {
    beforeEach(function () {
        $this->travelTo('2026-12-22');

        foreach (['DE' => ['Germany', 19, '7'], 'FR' => ['France', 20, '5.5 / 10'], 'PL' => ['Poland', 23, '5 / 8'], 'GR' => ['Greece', 24, '6 / 13']] as $iso => [$name, $standard, $reduced]) {
            Country::factory()->create(['name' => $name, 'slug' => strtolower($name), 'iso_code' => $iso, 'standard_rate' => $standard, 'reduced_rate' => $reduced, 'super_reduced_rate' => null, 'parking_rate' => null, 'is_eu_member' => true]);
        }

        $this->request = [
            'quarter' => '2026-Q4',
            'home' => 'Germany',
            'sales' => [
                ['country' => 'fr', 'amount' => 120, 'date' => '2026-12-22'],
                ['country' => 'France', 'amount' => 11, 'rate' => 10, 'date' => '2026-12-22'],
                ['country' => 'PL', 'amount' => 123, 'currency' => 'PLN'],
                ['country' => 'EL', 'amount' => 124],
                ['country' => 'DE', 'amount' => 119],
                ['country' => 'US', 'amount' => 100],
            ],
            'exchange_rates' => ['PLN' => 4],
        ];
    });

    it('takes a rate that ended in the quarter up to its last day', function () {
        VatRateChange::factory()->create(['country_id' => Country::firstWhere('iso_code', 'FR')->id, 'rate_type' => 'reduced', 'category' => null, 'old_rate' => 8.5, 'new_rate' => 10, 'change_date' => '2026-11-01']);

        expect(OssReturn::countries()['FR']['reduced'])->toContain(['rate' => 8.5, 'from' => null, 'to' => '2026-10-31']);
    });

    it('takes the reduced rates of the day', function (string $iso, float $rate, string $quarter, string $day, bool $taken) {
        [$standard, $reduced] = ['LT' => [21, '5 / 12'], 'RO' => [21, '11'], 'LU' => [17, '8']][$iso];
        Country::factory()->create(['iso_code' => $iso, 'slug' => strtolower($iso), 'standard_rate' => $standard, 'reduced_rate' => $reduced, 'super_reduced_rate' => null, 'parking_rate' => null, 'is_eu_member' => true]);

        $answer = OssReturn::answer(['quarter' => $quarter, 'home' => 'DE', 'sales' => [['country' => $iso, 'amount' => 100, 'date' => $day, 'rate' => $rate]]]);

        expect($answer['left_out'][0]['reason'] ?? null)->toBe($taken ? null : 'rate');
    })->with([
        ['LT', 9.0, '2025-Q4', '2025-12-31', true],
        ['LT', 12.0, '2025-Q4', '2025-12-31', false],
        ['LT', 12.0, '2026-Q1', '2026-01-01', true],
        ['RO', 9.0, '2025-Q3', '2025-07-31', true],
        ['RO', 11.0, '2025-Q3', '2025-07-31', false],
        ['LU', 7.0, '2023-Q4', '2023-12-31', true],
        ['LU', 8.0, '2023-Q4', '2023-12-31', false],
        ['LU', 8.0, '2024-Q1', '2024-01-01', true],
    ]);

    it('does not use a corrected standard rate for days before the correction', function () {
        $country = Country::firstWhere('iso_code', 'FR');
        $country->vatRates()->create(['type' => 'standard', 'rate' => 20, 'effective_from' => '2014-01-01']);
        $country->update(['standard_rate' => 21]);

        expect(collect(OssReturn::countries()['FR']['standard'])->pluck('from', 'rate')->all())->toBe([21 => '2026-12-22', 20 => '2014-01-01']);
    });

    it('lists the countries without a model for every recorded rate', function () {
        $country = Country::firstWhere('iso_code', 'FR');
        $country->vatRates()->create(['type' => 'standard', 'rate' => 19.6, 'effective_from' => '2000-04-01', 'effective_to' => '2022-01-01']);
        $country->vatRates()->create(['type' => 'standard', 'rate' => 20, 'effective_from' => '2022-01-01']);
        $models = 0;
        Event::listen('eloquent.retrieved: '.VatRate::class, function () use (&$models) {
            $models++;
        });

        expect(OssReturn::countries()['FR']['standard'])->toBe([['from' => '2022-01-01', 'rate' => 20.0, 'to' => null], ['from' => '2000-04-01', 'rate' => 19.6, 'to' => '2021-12-31']])
            ->and($models)->toBe(0);
    });

    it('answers through the API', function () {
        $this->postJson('/api/v1/oss-return', $this->request)
            ->assertOk()
            ->assertJsonPath('data.quarter.due', '2027-01-31')
            ->assertJsonPath('data.rows.*.country.iso_code', ['FR', 'FR', 'GR', 'PL'])
            ->assertJsonPath('data.rows.*.vat', [20, 1, 24, 5.75])
            ->assertJsonPath('data.vat', 50.75)
            ->assertJsonPath('data.left_out.*.reason', ['outside', 'home'])
            ->assertJsonPath('data.left_out.1.sales', [5]);
    });

    it('says what is wrong with a request', function (array $change, string $word) {
        $this->postJson('/api/v1/oss-return', $change + $this->request)->assertUnprocessable()->assertSee($word);
    })->with([
        [['quarter' => '2020-Q1'], 'quarter'],
        [['quarter' => ['2026-Q4']], 'quarter'],
        [['home' => 'Atlantis'], 'home'],
        [['sales' => []], 'sales'],
        [['sales' => ['FR']], 'Sale 1'],
        [['sales' => [['country' => 'FR', 'amount' => 'ten']]], 'Sale 1'],
        [['exchange_rates' => ['PLN' => 0]], 'exchange_rates'],
        [['exchange_rates' => ['PLN' => 1e-300]], 'exchange_rates'],
        [['prices_include_vat' => 'maybe'], 'prices_include_vat'],
    ]);

    it('answers through the MCP server', function () {
        $call = fn (array $arguments) => $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'prepare_oss_return', 'arguments' => $arguments]])->assertOk()->json('result');

        expect($call($this->request)['structuredContent']['vat'])->toBe(50.75)
            ->and($call(['home' => ''] + $this->request)['isError'])->toBeTrue();
    });

    it('shows the page with the due dates and keeps the sales in the browser', function () {
        $this->get('/oss-vat-return')->assertOk()->assertSee('VAT per country for your OSS return')->assertSee('31 January 2027')
            ->assertDontSee('wire:model', false)->assertDontSee('wire:submit', false);
        $this->get('/de/oss-vat-return')->assertOk()->assertSee('MwSt. je Land für Ihre OSS-Meldung')->assertSee('31. Januar 2027');
    });
});
