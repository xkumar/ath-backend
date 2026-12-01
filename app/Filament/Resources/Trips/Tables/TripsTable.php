<?php

namespace App\Filament\Resources\Trips\Tables;

use App\Support\Options;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class TripsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('destination.name')->sortable(),
                TextColumn::make('activity.name')->toggleable(),
                TextColumn::make('duration_days')->suffix(' days')->sortable(),
                TextColumn::make('difficulty_name')->label('Difficulty')->toggleable(),
                TextColumn::make('booking_provider')->badge()->formatStateUsing(fn ($state) => Options::PROVIDER[$state] ?? $state),
                TextColumn::make('departures_count')->counts('departures')->label('Departures')->sortable(),
                TextColumn::make('import_report')->label('Import')->badge()->color('warning')->state(fn ($record) => $record->import_report ? 'To review' : null)->toggleable(),
                \App\Filament\Support\Trash::stateColumn(),
            ])
            ->filters([
                SelectFilter::make('destination')->relationship('destination', 'name'),
                \App\Filament\Support\Trash::stateFilter(),
                SelectFilter::make('booking_provider')->options(Options::PROVIDER)->label('Provider'),
                \Filament\Tables\Filters\Filter::make('to_review')->label('Imported, to review')->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->whereNotNull('import_report')),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), EditAction::make(), \App\Filament\Resources\Trips\TripResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
