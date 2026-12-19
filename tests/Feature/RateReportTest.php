<?php

use App\Livewire\RateReportForm;
use App\Models\Country;
use App\Models\RateReport;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->germany = Country::factory()->create([
        'name' => 'Germany',
        'slug' => 'germany',
        'iso_code' => 'DE',
        'standard_rate' => 19,
        'reduced_rate' => 7,
        'super_reduced_rate' => null,
        'parking_rate' => null,
    ]);
});

it('offers the report form on a country calculator page', function () {
    $this->get('/vat-calculator/germany')
        ->assertOk()
        ->assertSee('data-rate-report', false)
        ->assertSee('Report a wrong rate');
});

it('stores a report with the rate the page showed and no personal data', function () {
    Livewire::test(RateReportForm::class, ['countrySlug' => 'germany'])
        ->set('rateType', 'reduced')
        ->set('correctRate', '5,5')
        ->set('sourceUrl', ' https://example.org/vat ')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true)
        ->assertSee('We will check this rate');

    $report = RateReport::sole();

    expect($report->country_id)->toBe($this->germany->id)
        ->and($report->rate_type)->toBe('reduced')
        ->and((float) $report->shown_rate)->toBe(7.0)
        ->and((float) $report->reported_rate)->toBe(5.5)
        ->and($report->source_url)->toBe('https://example.org/vat')
        ->and($report->status)->toBe(RateReport::STATUS_NEW)
        ->and(array_keys($report->getAttributes()))->not->toContain('ip_address', 'ip_hash', 'email', 'user_agent');
});

it('rejects rates out of range, the rate already shown and links that are not web addresses', function (string $rate, string $source, string $field) {
    Livewire::test(RateReportForm::class, ['countrySlug' => 'germany'])
        ->set('correctRate', $rate)
        ->set('sourceUrl', $source)
        ->call('submit')
        ->assertHasErrors($field)
        ->assertSet('sent', false)
        ->assertSet('open', true);

    expect(RateReport::count())->toBe(0);
})->with([
    'empty rate' => ['', '', 'correctRate'],
    'not a number' => ['abc', '', 'correctRate'],
    'over 100' => ['101', '', 'correctRate'],
    'same as shown' => ['19', '', 'correctRate'],
    'script link' => ['21', 'javascript:alert(1)', 'sourceUrl'],
]);

it('drops bot submissions quietly and limits reports per visitor', function () {
    Livewire::test(RateReportForm::class, ['countrySlug' => 'germany'])
        ->set('correctRate', '21')
        ->set('website', 'https://spam.example')
        ->call('submit')
        ->assertSet('sent', true);

    expect(RateReport::count())->toBe(0);

    foreach (range(1, 5) as $attempt) {
        RateLimiter::hit('rate-report:'.sha1('127.0.0.1'), 3600);
    }

    Livewire::test(RateReportForm::class, ['countrySlug' => 'germany'])
        ->set('correctRate', '21')
        ->call('submit')
        ->assertHasErrors('correctRate')
        ->assertSee('Too many reports');

    expect(RateReport::count())->toBe(0);
});

it('lists reports in the admin panel', function () {
    RateReport::create(['country_id' => $this->germany->id, 'rate_type' => 'standard', 'shown_rate' => 19, 'reported_rate' => 21]);

    $this->actingAs(User::factory()->create(['email' => 'admin@vat.businesspress.io']))
        ->get('/admin/rate-reports')
        ->assertOk()
        ->assertSee('Germany')
        ->assertSee('Dismiss');

    $this->get('/admin/rate-reports/create')->assertNotFound();
});
