<?php

use App\Filament\Widgets\CountryStatsChart;
use App\Filament\Widgets\StatsOverview;
use Livewire\Livewire;

it('refreshes the dashboard figures once a minute', function (string $widget) {
    Livewire::test($widget)->assertSeeHtml('wire:poll.60s');
})->with([[StatsOverview::class], [CountryStatsChart::class]]);
