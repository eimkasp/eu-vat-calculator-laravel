<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CountryAnalyticResource;
use App\Models\CountryAnalytic;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestAnalytics extends TableWidget
{
    protected static ?int $sort = 2;

    public function table(Table $table): Table
    {
        return $table
            // Without its own order by id, Filament sorts equal times by ascending id, which reads the whole table.
            ->query(CountryAnalytic::query()->with('country')->latest()->latest('id')->limit(5))
            ->paginated(false)
            ->columns([
                TextColumn::make('country.name'),
                TextColumn::make('type')
                    ->badge()
                    ->color(fn (?string $state): string => CountryAnalyticResource::typeColor($state)),
                TextColumn::make('amount')
                    ->money('EUR'),
                TextColumn::make('created_at')
                    ->dateTime(),
            ]);
    }
}
