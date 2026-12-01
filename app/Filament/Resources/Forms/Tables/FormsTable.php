<?php

namespace App\Filament\Resources\Forms\Tables;

use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class FormsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['submissions as entries_count' => fn ($q) => $q->where('is_spam', false), 'submissions as unread_count' => fn ($q) => $q->where('is_spam', false)->where('is_read', false)]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->description(fn ($record) => $record->description),
                TextColumn::make('slug')->badge()->color('gray'),
                TextColumn::make('fields')->label('Fields')->state(fn ($record) => count($record->fields ?? [])),
                TextColumn::make('entries_count')->label('Entries')->sortable(),
                TextColumn::make('unread_count')->label('Unread')->badge()->color(fn ($state) => $state ? 'warning' : 'gray'),
                IconColumn::make('is_active')->boolean()->label('On'),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([
                Action::make('entries')->label('Entries')->icon('heroicon-o-inbox')->color('gray')
                    ->url(fn ($record) => FormSubmissionResource::getUrl('index', ['filters' => ['form_id' => ['value' => $record->id]]])),
                EditAction::make(),
                \App\Filament\Resources\Forms\FormResource::duplicateAction(),
            \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
