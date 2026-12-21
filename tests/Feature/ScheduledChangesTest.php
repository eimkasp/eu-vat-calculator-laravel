<?php

use App\Models\Country;
use App\Models\VatChangeSubscription;
use App\Models\VatRateChange;
use App\Support\Vat\ScheduledChanges;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-21 12:00:00');
    Cache::flush();

    foreach (['CZ' => ['Czech Republic', 'czech-republic', 21], 'HR' => ['Croatia', 'croatia', 25], 'LV' => ['Latvia', 'latvia', 21], 'SE' => ['Sweden', 'sweden', 25], 'GR' => ['Greece', 'greece', 24], 'DK' => ['Denmark', 'denmark', 25], 'NL' => ['Netherlands', 'netherlands', 21]] as $iso => [$name, $slug, $rate]) {
        Country::factory()->create(['name' => $name, 'slug' => $slug, 'iso_code' => $iso, 'standard_rate' => $rate, 'is_eu_member' => true]);
    }

    ScheduledChanges::apply();
});

it('describes every entry completely, with an official link and a label', function () {
    foreach (ScheduledChanges::CHANGES as $entry) {
        expect($entry['source_url'])->toStartWith('https://')
            ->and($entry['source'])->not->toBeEmpty()
            ->and($entry['announced_date'])->toBeLessThan($entry['change_date'])
            ->and(trans('ui.change_category.'.$entry['category'], [], 'en'))->not->toStartWith('ui.');
    }

    // One page exists per country, rate type and date.
    $pages = array_map(fn (array $entry) => $entry['iso'].$entry['rate_type'].$entry['change_date'], ScheduledChanges::CHANGES);
    expect($pages)->toBe(array_unique($pages));
});

it('adds each change once and leaves the current rates alone', function () {
    $rates = Country::orderBy('id')->get(['standard_rate', 'reduced_rate'])->toArray();

    expect(ScheduledChanges::apply())->toBe(0)
        ->and(VatRateChange::count())->toBe(count(ScheduledChanges::CHANGES))
        ->and(Country::orderBy('id')->get(['standard_rate', 'reduced_rate'])->toArray())->toBe($rates);

    $latvia = VatRateChange::where('category', 'staple_foods')->sole();
    expect($latvia->change_direction)->toBe('increase')
        ->and($latvia->change_date->toDateString())->toBe('2027-07-01');
});

it('names the goods on the changes pages instead of the whole rate', function () {
    $this->get('/vat-changes')->assertOk()->assertSee('Bread, milk, fresh poultry and eggs')->assertSee('href="/vat-changes/upcoming"', false);
    $this->get('/de/vat-changes')->assertOk()->assertSee('Brot, Milch, frisches Geflügel und Eier');
    $this->get('/vat-changes/upcoming')->assertOk()->assertSee('Croatia: natural gas, district heating and firewood');
    $this->get('/vat-changes/year/2027')->assertOk()->assertSee('Scheduled EU VAT rate changes in 2027');

    $this->get('/vat-changes/latvia/reduced/2027-07-01')
        ->assertOk()
        ->assertSee('Latvia: VAT on bread, milk, fresh poultry and eggs changes from 12% to 21%')
        ->assertDontSee('Latvia reduced VAT rate changes');
});

it('shows a change to the zero rate and lets visitors filter for it', function () {
    $this->get('/vat-changes/denmark/zero/2027-07-01')
        ->assertOk()
        ->assertSee('Denmark: VAT on books and e-books changes from 25% to 0%');
    $this->get('/vat-changes')->assertOk()->assertSee('<option value="zero">', false);
});

it('names the goods in the feed, the calendar, the API and llms-full.txt', function () {
    $this->get('/vat-changes/feed.xml')->assertOk()
        ->assertSee('Sweden: VAT on food 6% to 12%', false)
        ->assertDontSee('reduced VAT rate', false);
    $this->get('/vat-changes/calendar.ics')->assertOk()->assertSee('SUMMARY:Sweden: VAT on food 6% to 12%', false);
    $this->getJson('/api/vat-changes')->assertOk()->assertJsonFragment(['applies_to' => 'Food', 'change_date' => '2028-01-01']);
    $this->get('/llms-full.txt')->assertOk()->assertSee('| Sweden | reduced (food) | 6% | 12% | 2028-01-01 |', false);
});

it('counts only whole-rate changes in force towards stability', function () {
    VatRateChange::factory()->create([
        'country_id' => Country::where('iso_code', 'LV')->value('id'),
        'rate_type' => 'standard',
        'change_date' => '2012-07-01',
    ]);

    expect(VatRateChange::query()->inForce()->count())->toBe(1);
});

it('does not email subscribers about them', function () {
    Notification::fake();
    VatChangeSubscription::create([
        'email' => 'reader@example.test',
        'status' => VatChangeSubscription::STATUS_ACTIVE,
        'locale' => 'en',
        'source' => 'test',
    ]);

    $this->artisan('vat-changes:notify-subscribers')->assertSuccessful();

    Notification::assertNothingSent();
});
