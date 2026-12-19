<?php

use App\Models\Country;
use App\Models\VatRateChange;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();

    $germany = Country::factory()->create(['name' => 'Germany', 'slug' => 'germany', 'iso_code' => 'DE', 'standard_rate' => 19]);
    $norway = Country::factory()->create(['name' => 'Norway', 'slug' => 'norway', 'iso_code' => 'NO', 'standard_rate' => 25, 'is_eu_member' => false]);

    VatRateChange::factory()->create([
        'country_id' => $germany->id,
        'rate_type' => 'standard',
        'old_rate' => 16,
        'new_rate' => 19,
        'change_date' => now()->subMonths(3)->toDateString(),
        'change_direction' => 'increase',
        'source_url' => 'https://example.org/law?a=1&b=2',
    ]);
    VatRateChange::factory()->create([
        'country_id' => $germany->id,
        'rate_type' => 'reduced',
        'old_rate' => 7,
        'new_rate' => 5.5,
        'change_date' => now()->addMonths(2)->toDateString(),
        'change_direction' => 'decrease',
    ]);
    VatRateChange::factory()->create([
        'country_id' => $germany->id,
        'rate_type' => 'standard',
        'old_rate' => 15,
        'new_rate' => 16,
        'change_date' => now()->subYears(5)->toDateString(),
        'change_direction' => 'increase',
    ]);
    VatRateChange::factory()->create(['country_id' => $norway->id, 'rate_type' => 'standard', 'change_date' => now()->subMonth()->toDateString()]);
});

it('serves the changes as a well-formed Atom feed, upcoming changes first', function () {
    $response = $this->get('/vat-changes/feed.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/atom+xml; charset=UTF-8');

    $feed = simplexml_load_string($response->getContent());
    $base = rtrim((string) config('seo.canonical_url'), '/');
    $upcoming = now()->addMonths(2);

    expect($feed)->not->toBeFalse()
        ->and($feed->entry)->toHaveCount(3)
        ->and((string) $feed->entry[0]->title)->toBe('Germany: reduced VAT rate 7% to 5.5%, '.$upcoming->format('j F Y'))
        ->and((string) $feed->entry[0]->id)->toBe($base.'/vat-changes/germany/reduced/'.$upcoming->toDateString())
        ->and((string) $feed->entry[0]->summary)->toContain('changes from 7% to 5.5%')
        ->and((string) $feed->entry[1]->summary)->toContain('changed from 16% to 19%')
        ->and((string) $feed->entry[1]->summary)->toContain('Source: https://example.org/law?a=1&b=2')
        ->and($response->getContent())->not->toContain('Norway');
});

it('serves upcoming and recent changes as an iCalendar file with folded lines', function () {
    $response = $this->get('/vat-changes/calendar.ics')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');

    $ics = $response->getContent();
    $upcoming = now()->addMonths(2);

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")
        ->toEndWith("END:VCALENDAR\r\n")
        ->toContain('UID:vat-change-germany-reduced-'.$upcoming->toDateString().'@')
        ->toContain('DTSTART;VALUE=DATE:'.$upcoming->format('Ymd'))
        ->toContain('DTEND;VALUE=DATE:'.$upcoming->copy()->addDay()->format('Ymd'))
        ->toContain('SUMMARY:Germany: reduced VAT rate 7% to 5.5%')
        ->not->toContain('Norway')
        ->and(substr_count($ics, 'BEGIN:VEVENT'))->toBe(2);

    foreach (explode("\r\n", $ics) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
    }
});

it('links both feeds from the changes page and lists them for AI assistants', function () {
    $this->get('/vat-changes')
        ->assertOk()
        ->assertSee('type="application/atom+xml"', false)
        ->assertSee('data-change-feed="atom"', false)
        ->assertSee('data-change-feed="calendar"', false)
        ->assertSee('/vat-changes/calendar.ics', false);

    $this->get('/llms.txt')->assertOk()->assertSee('/vat-changes/feed.xml', false);
});
