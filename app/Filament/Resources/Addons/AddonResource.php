<?php

namespace App\Filament\Resources\Addons;

use App\Filament\Resources\Addons\Pages\ManageAddons;
use App\Models\Addon;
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

class AddonResource extends Resource
{
    protected static ?string $model = Addon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Bookings';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Add-ons';

    protected static ?string $modelLabel = 'add-on';

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('name')->required(),
            \Filament\Forms\Components\TextInput::make('price_cents')->label('Price')->prefix('USD')->numeric()->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round($state * 100)),
            \Filament\Forms\Components\Select::make('pricing_unit')->options(['per_person'=>'Per person','per_booking'=>'Per booking','per_day'=>'Per day'])->required()->default('per_person'),
            \Filament\Forms\Components\TextInput::make('max_qty')->numeric()->label('Maximum quantity'),
            \Filament\Forms\Components\Textarea::make('description')->rows(3)->columnSpanFull(),
                        \Filament\Forms\Components\Toggle::make('is_active')->default(true),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0)
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('price_cents')->label('Price')->money('USD', divideBy: 100),
                \Filament\Tables\Columns\TextColumn::make('pricing_unit')->badge(),
                \Filament\Tables\Columns\TextColumn::make('trips_count')->counts('trips')->label('Trips'),
                \Filament\Tables\Columns\IconColumn::make('is_active')->boolean()
            ])
            ->filters([
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\Addons\AddonResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAddons::route('/'),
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
        return \App\Filament\Actions\DuplicateRecord::make(pivots: ['trips']);
    }
}
