<?php

namespace App\Filament\Resources\Posts\Tables;

use Filament\Tables\Table;

class PostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('published_at')
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('image'),
                \Filament\Tables\Columns\TextColumn::make('title')->searchable()->limit(50),
                \Filament\Tables\Columns\TextColumn::make('category.name'),
                \Filament\Tables\Columns\TextColumn::make('import_report')->label('Import')->badge()->color('warning')->state(fn ($record) => $record->import_report ? 'To review' : null)->toggleable(),
                \App\Filament\Support\Trash::stateColumn(),
                \Filament\Tables\Columns\TextColumn::make('published_at')->dateTime()->sortable()
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('post_category_id')->label('Category')->options(fn () => \App\Models\PostCategory::orderBy('name')->pluck('name', 'id'))->query(fn ($query, array $data) => filled($data['value'] ?? null) ? $query->inCategory((int) $data['value']) : $query),
                \Filament\Tables\Filters\Filter::make('to_review')->label('Imported, to review')->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->whereNotNull('import_report')),
                \App\Filament\Support\Trash::stateFilter(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), \Filament\Actions\EditAction::make(), \App\Filament\Resources\Posts\PostResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }
}
