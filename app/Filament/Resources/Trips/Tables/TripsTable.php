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
                TextColumn::make('status')->badge()->color(fn ($state) => match ($state) { 'published' => 'success', 'archived' => 'gray', default => 'warning' }),
            ])
            ->filters([
                SelectFilter::make('destination')->relationship('destination', 'name'),
                SelectFilter::make('status')->options(Options::TRIP_STATUS),
                SelectFilter::make('booking_provider')->options(Options::PROVIDER)->label('Provider'),
                TrashedFilter::make(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), EditAction::make(), \App\Filament\Resources\Trips\TripResource::duplicateAction()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make(), RestoreBulkAction::make()])]);
    }
}
