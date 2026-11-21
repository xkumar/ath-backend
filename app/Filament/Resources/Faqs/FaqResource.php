<?php

namespace App\Filament\Resources\Faqs;

use App\Filament\Resources\Faqs\Pages\ManageFaqs;
use App\Models\Faq;
use BackedEnum;
use UnitEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FaqResource extends Resource
{
    protected static ?string $model = Faq::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Reviews & Trust';

    /** Not shown in the menu: this is no longer managed as a separate list. */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static ?int $navigationSort = 4;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('question')->required()->columnSpanFull(),
            \Filament\Forms\Components\RichEditor::make('answer')->required()->columnSpanFull(),
            \Filament\Forms\Components\TextInput::make('group_name')->label('Group'),
            \Filament\Forms\Components\Select::make('trip_id')->relationship('trip','title')->searchable()->preload()->placeholder('All pages (global FAQ)')->label('Only for this trip'),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0)
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('question')->searchable()->limit(60),
                \Filament\Tables\Columns\TextColumn::make('group_name')->label('Group'),
                \Filament\Tables\Columns\TextColumn::make('trip.title')->placeholder('Global'),
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('trip')->relationship('trip','title'),
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\Faqs\FaqResource::duplicateAction()])
            ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageFaqs::route('/'),
        ];
    }

    /** The "Duplicate" button: copies the record with what belongs to it (lists and edit page). */
    public static function duplicateAction(): \Filament\Actions\ReplicateAction
    {
        return \App\Filament\Actions\DuplicateRecord::make();
    }
}
