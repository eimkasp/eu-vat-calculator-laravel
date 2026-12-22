<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RateReportResource\Pages;
use App\Models\RateReport;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Rates that visitors or the weekly check against the Commission's database flagged. Check the source, correct the
 * country if the report holds, then close it. The weekly check closes its own reports once the rates agree again, and
 * does not file a difference again after someone dismissed it.
 */
class RateReportResource extends Resource
{
    private const ORIGINS = [
        RateReport::ORIGIN_VISITOR => 'Visitor',
        RateReport::ORIGIN_COMMISSION => 'Commission check',
    ];

    protected static ?string $model = RateReport::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    protected static string|UnitEnum|null $navigationGroup = 'Content';

    public static function getNavigationBadge(): ?string
    {
        $open = RateReport::query()->where('status', RateReport::STATUS_NEW)->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('Reported')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('country.name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('origin')
                    ->label('From')
                    ->badge()
                    ->color(fn (string $state): string => $state === RateReport::ORIGIN_COMMISSION ? 'info' : 'gray')
                    ->formatStateUsing(fn (string $state): string => self::ORIGINS[$state] ?? $state),
                TextColumn::make('rate_type')
                    ->badge(),
                TextColumn::make('shown_rate')
                    ->label('Shown')
                    ->suffix('%')
                    ->placeholder('—'),
                TextColumn::make('reported_rate')
                    ->label('Reported rate')
                    ->suffix('%')
                    ->placeholder('Not listed'),
                TextColumn::make('listed_on')
                    ->label('List of')
                    ->date()
                    ->placeholder('—'),
                TextColumn::make('source_url')
                    ->label('Source')
                    ->limit(40)
                    ->url(fn (RateReport $record): ?string => $record->source_url, shouldOpenInNewTab: true)
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        RateReport::STATUS_NEW => 'warning',
                        RateReport::STATUS_CORRECTED => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('locale')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('origin')
                    ->label('From')
                    ->options(self::ORIGINS),
                SelectFilter::make('status')
                    ->options([
                        RateReport::STATUS_NEW => 'New',
                        RateReport::STATUS_CORRECTED => 'Corrected',
                        RateReport::STATUS_DISMISSED => 'Dismissed',
                    ]),
            ])
            ->recordActions([
                Action::make('corrected')
                    ->label('Corrected')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (RateReport $record): bool => $record->status === RateReport::STATUS_NEW)
                    ->action(fn (RateReport $record) => $record->update(['status' => RateReport::STATUS_CORRECTED])),
                Action::make('dismiss')
                    ->label('Dismiss')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (RateReport $record): bool => $record->status === RateReport::STATUS_NEW)
                    ->action(fn (RateReport $record) => $record->update(['status' => RateReport::STATUS_DISMISSED])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRateReports::route('/'),
        ];
    }
}
