<?php

namespace App\Filament\Resources\Redirects;

use App\Filament\Resources\Redirects\Pages\ManageRedirects;
use App\Models\Redirect;
use App\Models\Slug;
use App\Models\Trip;
use BackedEnum;
use Closure;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Website > Redirects: an old address that sends visitors and search engines to a new one. */
class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnRight;

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('from_path')->label('Old address')->required()->maxLength(255)->placeholder('/old-page/')->columnSpanFull()
                ->helperText('Starts with a slash. End it with * to cover a whole group, for example /category/* (with a * in the new address, the matching part is carried over).')
                ->dehydrateStateUsing(fn ($state) => Redirect::normalize($state, true))
                ->rules([fn ($record): Closure => function (string $attribute, $value, Closure $fail) use ($record) {
                    $norm = Redirect::normalize($value, true);
                    if (Redirect::where('from_path', $norm)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                        $fail('There is already a redirect for this address.');
                    }
                    // an address that is a live page would be hidden by the redirect
                    $live = (preg_match('#^/trip/([^/*]+)/$#', $norm, $m) && Trip::where('slug', $m[1])->exists())
                        || (preg_match('#^/([^/*]+)/$#', $norm, $m) && Slug::where('slug', $m[1])->exists());
                    if ($live) {
                        $fail('This address is a live page of the site, so a redirect would hide it. Change or delete the page first.');
                    }
                }]),
            Select::make('status_code')->label('Type')->options(Redirect::TYPES)->default(301)->required()->live()->native(false)
                ->helperText('301 for a page that moved for good (search engines follow it). 302 for a short-term move. 410 for a page that is gone.'),
            Toggle::make('is_active')->label('On')->default(true)->inline(false),
            TextInput::make('to_path')->label('New address')->maxLength(500)->placeholder('/new-page/ or https://…')->columnSpanFull()
                ->required(fn ($get) => (int) $get('status_code') !== 410)->visible(fn ($get) => (int) $get('status_code') !== 410)
                ->rules([fn ($get, $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                    if ($value && Redirect::wouldLoop((string) $get('from_path'), $value, $record?->getKey())) {
                        $fail('This would send visitors round in a circle.');
                    }
                }]),
            TextInput::make('note')->maxLength(300)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('from_path')->label('Old address')->searchable()->copyable(),
                TextColumn::make('to_path')->label('New address')->searchable()->limit(60)->placeholder('(gone)'),
                TextColumn::make('status_code')->label('Type')->badge()->formatStateUsing(fn ($state) => Redirect::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ((int) $state) { 301 => 'success', 302 => 'warning', default => 'gray' }),
                TextColumn::make('hits')->label('Used')->numeric()->sortable(),
                ToggleColumn::make('is_active')->label('On'),
                TextColumn::make('note')->limit(40)->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status_code')->label('Type')->options(Redirect::TYPES),
                TernaryFilter::make('is_active')->label('On'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRedirects::route('/')];
    }
}
