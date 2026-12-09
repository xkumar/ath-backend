<?php

namespace App\Filament\Resources\Reviews;

use App\Filament\Resources\Reviews\Pages\ManageReviews;
use App\Models\Review;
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
use Filament\Forms\Components\DatePicker;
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

class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'Reviews & Trust';

    protected static ?int $navigationSort = 1;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('name')->required(),
            \Filament\Forms\Components\TextInput::make('country'),
            \Filament\Forms\Components\Select::make('rating')->options([5=>'5 stars',4=>'4 stars',3=>'3 stars',2=>'2 stars',1=>'1 star'])->required()->default(5),
            \Filament\Forms\Components\Select::make('source')->options(['tripadvisor'=>'Tripadvisor','google'=>'Google','trustpilot'=>'Trustpilot','exped'=>'Exped','direct'=>'Direct'])->required()->default('tripadvisor'),
            \Filament\Forms\Components\TextInput::make('title')->columnSpanFull(),
            \Filament\Forms\Components\Textarea::make('body')->required()->rows(5)->columnSpanFull(),
            \Filament\Forms\Components\DatePicker::make('reviewed_at'),
            \Awcodes\Curator\Components\Forms\CuratorPicker::make('photo_media_id')->label('Reviewer photo'),
            \Filament\Forms\Components\Select::make('trips')->relationship('trips','title')->multiple()->preload()->searchable()->label('Shown on these trips')->columnSpanFull(),
            \Filament\Forms\Components\Select::make('teamMembers')->relationship('teamMembers', 'name')->multiple()->preload()->searchable()->label('Guides')->columnSpanFull()
                ->helperText('Shown on the profile page of each guide you choose. One review can belong to several guides.'),
            \Filament\Forms\Components\Toggle::make('is_featured')->label('Show on the home page'),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0)
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            // Newest review first; the ones without a date come last, as on the website.
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id'))
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('country'),
                \Filament\Tables\Columns\TextColumn::make('rating')->formatStateUsing(fn ($state) => str_repeat('★', (int) $state))->sortable(),
                \Filament\Tables\Columns\TextColumn::make('source')->badge()->sortable(),
                \Filament\Tables\Columns\TextColumn::make('title')->limit(40),
                \Filament\Tables\Columns\IconColumn::make('is_featured')->boolean()->label('Home'),
                \Filament\Tables\Columns\TextColumn::make('reviewed_at')->date()->sortable()
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('source')->options(['tripadvisor'=>'Tripadvisor','google'=>'Google','trustpilot'=>'Trustpilot','exped'=>'Exped','direct'=>'Direct']),
                \Filament\Tables\Filters\TernaryFilter::make('is_featured')->label('On home page'),
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\Filament\Actions\EditAction::make(), \App\Filament\Resources\Reviews\ReviewResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageReviews::route('/'),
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
        return \App\Filament\Actions\DuplicateRecord::make(pivots: ['trips', 'teamMembers']);
    }
}
