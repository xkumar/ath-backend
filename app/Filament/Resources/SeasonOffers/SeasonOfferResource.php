<?php

namespace App\Filament\Resources\SeasonOffers;

use App\Filament\Resources\SeasonOffers\Pages\ManageSeasonOffers;
use App\Models\SeasonOffer;
use BackedEnum;
use UnitEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SeasonOfferResource extends Resource
{
    protected static ?string $model = SeasonOffer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Offers & Pricing';

    protected static ?int $navigationSort = 1;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('title')->required()->columnSpanFull()->helperText('Shown on the /offers/ page, e.g. "Christmas & New Year offer".'),
            \Filament\Forms\Components\TextInput::make('banner_text')->label('Top bar text')->columnSpanFull()->helperText('Shown in the bar above the header on every page while the offer runs, with a countdown to the end date. Leave empty to use the title.'),
            \Filament\Forms\Components\TextInput::make('banner_url')->label('Top bar link')->placeholder('/offers/')->helperText('Where "See offers" goes. Leave empty for /offers/.')->columnSpanFull(),
            \Filament\Forms\Components\Textarea::make('description')->rows(3)->columnSpanFull(),
            \Filament\Forms\Components\DateTimePicker::make('starts_at')->required()->native(false),
            \Filament\Forms\Components\DateTimePicker::make('ends_at')->required()->native(false)->label('Ends (countdown deadline)')->after('starts_at')
                ->rule(fn ($get, $record) => function (string $attribute, $value, \Closure $fail) use ($get, $record) {
                    $clash = \App\Models\SeasonOffer::where('is_active', true)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))
                        ->where('starts_at', '<=', $value)->where('ends_at', '>=', $get('starts_at'))->exists();
                    if ($get('is_active') && $clash) { $fail('Another active offer overlaps these dates. Only one offer can run at a time.'); }
                }),
            \Filament\Forms\Components\Toggle::make('is_active')->default(true),
            \Filament\Forms\Components\Select::make('trips')->label('Trips on this offer')->relationship('trips', 'title')->multiple()->searchable()->preload()->live()->columnSpanFull()
                ->helperText('The offer title shows on these trips\' cards and price cards, and they are listed on the /offers/ page. A trip can be on one offer at a time: picking a trip here moves it from any other offer.'),
            \Filament\Forms\Components\Repeater::make('promoCodes')->relationship()->label('Promo codes')->columnSpanFull()->defaultItems(0)->addActionLabel('Add a promo code')
                ->itemLabel(fn (array $state): ?string => filled($state['code'] ?? null) ? strtoupper($state['code']).' · '.(($state['type'] ?? 'percent') === 'fixed' ? 'USD '.($state['value'] ?? '') : ($state['value'] ?? '').'%').' off' : null)
                ->collapsible()->columns(2)
                ->helperText('These set the offer price: while the offer runs, each trip shows its price with the discount of its code, the old price struck through, and travellers pay the offer price (no code to type). Pick the trips a code is for (empty = every trip on this offer). If a trip has several codes, the lowest price is used.')
                ->schema([
                    \Filament\Forms\Components\TextInput::make('code')->required()->maxLength(40)->dehydrateStateUsing(fn ($state) => strtoupper(trim($state))),
                    \Filament\Forms\Components\Select::make('type')->label('Discount type')->options(['percent' => 'Percent (%)', 'fixed' => 'Amount (USD)'])->required()->default('percent')->live(),
                    \Filament\Forms\Components\TextInput::make('value')->label('Discount')->numeric()->required()->minValue(1)->maxValue(fn ($get) => $get('type') === 'percent' ? 100 : null)
                        ->prefix(fn ($get) => $get('type') === 'fixed' ? 'USD' : null)->suffix(fn ($get) => $get('type') === 'percent' ? '%' : 'off the trip price'),
                    \Filament\Forms\Components\Select::make('scope')->label('Trips')->multiple()->searchable()->placeholder('All trips')
                        ->preload()->options(fn () => \App\Models\Trip::orderBy('title')->pluck('title', 'id')->all())
                        ->rule(fn ($get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                            // a code can only be for trips that are on this offer
                            if (array_diff(array_map('intval', (array) $value), array_map('intval', (array) $get('../../trips')))) { $fail('Add these trips to "Trips on this offer" first.'); }
                        })
                        ->helperText('Trips of this offer (add them to "Trips on this offer" first). Empty = every trip on the offer.'),
                    \Filament\Forms\Components\Toggle::make('is_active')->label('Switched on')->default(true),
                ]),
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('starts_at')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('title')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('starts_at')->dateTime()->sortable(),
                \Filament\Tables\Columns\TextColumn::make('ends_at')->dateTime()->sortable(),
                \Filament\Tables\Columns\IconColumn::make('is_active')->boolean()
            ])
            ->filters([
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\SeasonOffers\SeasonOfferResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSeasonOffers::route('/'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    /** The "Duplicate" button: copies the record with what belongs to it (lists and edit page). */
    public static function duplicateAction(): \Filament\Actions\ReplicateAction
    {
        return \App\Filament\Actions\DuplicateRecord::make();
    }
}
