<?php

namespace App\Filament\Resources\Pages\Tables;

use Filament\Tables\Table;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('title')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('slug'),
                \Filament\Tables\Columns\TextColumn::make('template')->badge(),
                \App\Filament\Support\Trash::stateColumn()
            ])
            ->filters([
                \App\Filament\Support\Trash::stateFilter(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), \Filament\Actions\EditAction::make(), \App\Filament\Resources\Pages\PageResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
