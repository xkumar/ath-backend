<?php

namespace App\Filament\Resources\Destinations\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class DestinationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('image'),
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('slug'),
                \Filament\Tables\Columns\TextColumn::make('deposit_percent')->suffix('%')->label('Deposit'),
                \Filament\Tables\Columns\TextColumn::make('trips_count')->counts('trips')->label('Trips'),
                \Filament\Tables\Columns\IconColumn::make('is_active')->boolean()
            ])
            ->filters([
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), \Filament\Actions\EditAction::make(), \App\Filament\Resources\Destinations\DestinationResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
