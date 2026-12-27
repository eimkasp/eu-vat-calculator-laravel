<?php

use App\Filament\Resources\CountryAnalyticResource\Pages\ListCountryAnalytics;
use App\Filament\Widgets\CountryStatsChart;
use App\Filament\Widgets\LatestAnalytics;
use App\Filament\Widgets\StatsOverview;
use App\Models\Country;
use App\Models\CountryAnalytic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-25 15:30:00');
    $this->actingAs(User::factory()->create(['email' => 'admin@vat.businesspress.io']));

    $this->record = function (string $createdAt, string $type = 'view'): CountryAnalytic {
        $country = Country::query()->first() ?? Country::factory()->create();

        return CountryAnalytic::query()->forceCreate(['country_id' => $country->id, 'type' => $type, 'created_at' => $createdAt]);
    };
});

it('reads the analytics table through an index on the dashboard', function () {
    ($this->record)('2026-12-25 12:00:00', 'calculator');
    DB::enableQueryLog();

    foreach ([StatsOverview::class, LatestAnalytics::class, CountryStatsChart::class] as $widget) {
        Livewire::test($widget)->assertOk();
    }

    $queries = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains($query['query'], 'from "country_analytics"'))->values();
    DB::disableQueryLog();
    expect($queries)->toHaveCount(5);

    foreach ($queries as $query) {
        $plan = collect(DB::select('explain query plan '.$query['query'], $query['bindings']))->pluck('detail')->implode("\n");

        // The latest rows are the end of an index, so only that query may walk one instead of searching it.
        expect($plan)->toMatch(str_contains($query['query'], ' where ') ? '/^SEARCH/' : '/^SCAN country_analytics USING INDEX/')
            ->not->toContain('ORDER BY');
    }
});

it('charts whole days from seven days ago', function () {
    foreach (['2026-12-17 23:59:59', '2026-12-18 00:00:00', '2026-12-18 23:59:59', '2026-12-25 15:30:00'] as $createdAt) {
        ($this->record)($createdAt);
    }

    $data = (fn () => $this->getData())->call(new CountryStatsChart);

    expect($data['labels'])->toBe(['Dec 18', 'Dec 25'])
        ->and($data['datasets'])->toBe([['label' => 'View', 'data' => [2, 1]]]);
});

it('filters the analytics list by whole days, both ends included', function () {
    $before = ($this->record)('2026-12-09 23:59:59');
    $first = ($this->record)('2026-12-10 00:00:00');
    $last = ($this->record)('2026-12-12 23:59:59');
    $after = ($this->record)('2026-12-13 00:00:00');

    Livewire::test(ListCountryAnalytics::class)
        ->filterTable('created_at', ['from' => '2026-12-10', 'until' => '2026-12-12'])
        ->assertCanSeeTableRecords([$first, $last])
        ->assertCanNotSeeTableRecords([$before, $after]);
});
