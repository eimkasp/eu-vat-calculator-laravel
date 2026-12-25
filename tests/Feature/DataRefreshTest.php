<?php

use App\Jobs\GenerateVatRateChanges;
use App\Jobs\UpdateVatRates;
use App\Jobs\VerifyVatRatesIntegrity;
use App\Models\Country;
use App\Models\VatRate;
use App\Models\VatRateChange;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// ── VAT History Page ──────────────────────────────────────────────────────

it('vat-changes page shows country filter', function () {
    $country = Country::factory()->create(['name' => 'TestCountry', 'iso_code' => 'TC']);
    VatRateChange::factory()->for($country)->create(['rate_type' => 'standard', 'old_rate' => 20, 'new_rate' => 21]);
    VatRateChange::factory()->for($country)->create(['rate_type' => 'reduced', 'old_rate' => 9, 'new_rate' => 10]);

    $this->get('/vat-changes')
        ->assertStatus(200)
        ->assertSee('VAT Rate Changes History')
        ->assertSee('Country stability')
        ->assertSee('All countries')
        ->assertSee('TestCountry')
        ->assertSee('All types')
        ->assertSee('Standard');
});

it('vat-changes page hides the type filter when only one rate type has changes', function () {
    $country = Country::factory()->create(['name' => 'TestCountry', 'iso_code' => 'TC']);
    VatRateChange::factory()->for($country)->create(['rate_type' => 'standard', 'old_rate' => 20, 'new_rate' => 21]);

    $this->get('/vat-changes')
        ->assertStatus(200)
        ->assertSee('TestCountry')
        ->assertDontSee('All types');
});

it('vat-changes page shows empty state when no changes', function () {
    $this->get('/vat-changes')
        ->assertStatus(200)
        ->assertSee('No VAT rate changes found');
});

// ── Navigation links to vat-changes ──────────────────────────────────────

it('header navigation includes vat history link', function () {
    $response = $this->get('/');
    $response->assertStatus(200);
    expect($response->getContent())->toContain('VAT history');
});

it('homepage widget has full history link', function () {
    $response = $this->get('/');
    $response->assertStatus(200);
    expect($response->getContent())->toContain('Full history');
});

// ── Data Refresh Jobs ──────────────────────────────────────────────────────

it('verify integrity job syncs every rate type but the reduced rates', function () {
    $country = Country::factory()->create([
        'iso_code' => 'XX',
        'standard_rate' => 15.0,
        'reduced_rate' => '5 / 9',
        'super_reduced_rate' => 3.0,
        'parking_rate' => 11.0,
    ]);

    foreach (['standard' => 20.0, 'reduced' => 7.0, 'super_reduced' => 4.0, 'parking' => 12.0] as $type => $rate) {
        VatRate::create(['country_id' => $country->id, 'type' => $type, 'rate' => $rate, 'effective_from' => now()->subYear(), 'source' => 'test']);
    }

    (new VerifyVatRatesIntegrity)->handle();

    $country->refresh();
    expect((float) $country->standard_rate)->toBe(20.0)
        ->and((float) $country->super_reduced_rate)->toBe(4.0)
        ->and((float) $country->parking_rate)->toBe(12.0)
        ->and($country->reduced_rate)->toBe('5 / 9');
});

it('generate changes job creates change records', function () {
    $country = Country::factory()->create(['iso_code' => 'YY']);

    VatRate::create([
        'country_id' => $country->id,
        'type' => 'standard',
        'rate' => 18.0,
        'effective_from' => '2020-01-01',
        'source' => 'test',
    ]);

    VatRate::create([
        'country_id' => $country->id,
        'type' => 'standard',
        'rate' => 20.0,
        'effective_from' => '2022-01-01',
        'source' => 'test',
    ]);

    $job = new GenerateVatRateChanges;
    $job->handle();

    $changes = VatRateChange::where('country_id', $country->id)->get();
    expect($changes)->toHaveCount(1);
    expect((float) $changes->first()->old_rate)->toBe(18.0);
    expect((float) $changes->first()->new_rate)->toBe(20.0);
    expect($changes->first()->change_direction)->toBe('increase');
});

// ── Artisan vat:refresh command ─────────────────────────────────────────

it('vat:refresh command has expected options', function () {
    $this->artisan('vat:refresh --help')
        ->expectsOutputToContain('skip-download')
        ->expectsOutputToContain('no-changes')
        ->expectsOutputToContain('queue')
        ->assertExitCode(0);
});

// ── Scheduled jobs ──────────────────────────────────────────────────────

it('schedules the rate jobs in the order they depend on each other', function () {
    $times = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event) => [$event->command ? str($event->command)->afterLast(' ')->toString() : $event->description => $event->expression]);

    expect($times)->toMatchArray([
        UpdateVatRates::class => '0 3 * * 1',
        VerifyVatRatesIntegrity::class => '0 4 * * *',
        GenerateVatRateChanges::class => '30 4 * * *',
        'vat-changes:notify-subscribers' => '0 5 * * *',
        'vat:check-commission' => '15 5 * * 1',
        'vat:import-goods-rates' => '20 5 * * 1',
        'og-image:countries' => '30 5 * * *',
    ]);
});
