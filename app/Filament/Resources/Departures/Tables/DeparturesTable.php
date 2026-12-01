<?php

namespace App\Filament\Resources\Departures\Tables;

use App\Support\Options;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Table;

class DeparturesTable
{
    public static function configure(Table $table, bool $withTrip = true): Table
    {
        return $table
            ->defaultSort('start_date')
            ->paginated([25, 50, 100])
            ->columns([
                ...($withTrip ? [TextColumn::make('trip.title')->searchable()->sortable()] : []),
                TextColumn::make('start_date')->date('D, M j, Y')->sortable(),
                TextColumn::make('end_date')->date('M j, Y')->sortable(),
                TextColumn::make('seats')->state(fn ($record) => $record->hasSeatLimit() ? $record->seats_booked.' / '.$record->capacity : $record->seats_booked.' booked (no limit)'),
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'available' => 'success', 'guaranteed' => \Filament\Support\Colors\Color::Emerald, 'limited' => 'danger', 'selling_fast' => 'warning', default => 'gray' })
                    ->formatStateUsing(fn ($state) => Options::DEPARTURE_STATUS[$state] ?? $state),
                TextColumn::make('kind')->badge()->formatStateUsing(fn ($state) => Options::DEPARTURE_KIND[$state] ?? $state)->toggleable(),
                TextColumn::make('price_override_cents')->label('Custom price')->money('USD', divideBy: 100)->placeholder('Trip price')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('trip')->relationship('trip', 'title')->visible($withTrip),
                SelectFilter::make('status')->options(Options::DEPARTURE_STATUS),
                Filter::make('date_range')->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn ($query, array $data) => $query->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('start_date', '>=', $v))->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('start_date', '<=', $v))),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
