<?php

namespace App\Filament\Resources\TrustItems;

use App\Filament\Resources\TrustItems\Pages\ManageTrustItems;
use App\Models\TrustItem;
use BackedEnum;
use UnitEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TrustItemResource extends Resource
{
    protected static ?string $model = TrustItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Reviews & Trust';

    /** Not shown in the menu: this is no longer managed as a separate list. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?int $navigationSort = 3;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\Select::make('kind')->options(['award'=>'Award','legal_document'=>'Legal document','fleet'=>'Fleet vehicle','representative'=>'Worldwide representative'])->required()->live(),
            \Filament\Forms\Components\TextInput::make('name')->required(),
            \Filament\Forms\Components\Textarea::make('description')->rows(3)->columnSpanFull(),
            \Awcodes\Curator\Components\Forms\CuratorPicker::make('media_id')->label('Logo or photo'),
            \Filament\Forms\Components\TextInput::make('link')->url(),
            \Filament\Forms\Components\KeyValue::make('data')->label('Extra details (e.g. phone, country, year)')->columnSpanFull(),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0),
            \Filament\Forms\Components\Toggle::make('is_active')->default(true)
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('image'),
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('kind')->badge(),
                \Filament\Tables\Columns\IconColumn::make('is_active')->boolean()
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('kind')->options(['award'=>'Award','legal_document'=>'Legal document','fleet'=>'Fleet vehicle','representative'=>'Worldwide representative']),
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\TrustItems\TrustItemResource::duplicateAction()])
            ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTrustItems::route('/'),
        ];
    }

    /** The "Duplicate" button: copies the record with what belongs to it (lists and edit page). */
    public static function duplicateAction(): \Filament\Actions\ReplicateAction
    {
        return \App\Filament\Actions\DuplicateRecord::make();
    }
}
