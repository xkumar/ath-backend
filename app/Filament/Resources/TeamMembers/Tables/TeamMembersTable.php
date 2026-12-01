<?php

namespace App\Filament\Resources\TeamMembers\Tables;

use Filament\Tables\Table;

class TeamMembersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('photo')->circular(),
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('designation'),
                \Filament\Tables\Columns\TextColumn::make('categories')->badge()->formatStateUsing(fn ($state) => \App\Models\TeamMember::CATEGORIES[$state] ?? $state),
                \Filament\Tables\Columns\TextColumn::make('import_report')->label('Import')->badge()->color('warning')->state(fn ($record) => $record->import_report ? 'To review' : null)->toggleable(),
                \Filament\Tables\Columns\IconColumn::make('is_active')->boolean()
            ])
            ->filters([
                \Filament\Tables\Filters\Filter::make('to_review')->label('Imported, to review')->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->whereNotNull('import_report')),
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), \Filament\Actions\EditAction::make(), \App\Filament\Resources\TeamMembers\TeamMemberResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
