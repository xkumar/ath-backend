<?php

namespace App\Filament\Resources\Regions;

use App\Filament\Resources\Regions\Pages\ManageRegions;
use App\Models\Region;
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
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class RegionResource extends Resource
{
    protected static ?string $model = Region::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Trips & Places';

    protected static ?int $navigationSort = 4;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            Section::make('Region')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', \Illuminate\Support\Str::slug($state.' treks'))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->rule(fn ($record) => \App\Support\SlugRule::for('region', $record?->id))
                    ->helperText('URL: /{slug}/. Name it like /everest-region-treks/ (the region and the word "treks").'),
                Select::make('destination_id')->relationship('destination', 'name')->preload()->label('Destination')->helperText('Used for the breadcrumb (Home > Nepal > ...).'),
                Select::make('activity_id')->relationship('activity', 'name')->preload()->label('Activity')->helperText('The page above it in the breadcrumb, for example Trekking in Nepal.'),
                TextInput::make('sort')->numeric()->default(0),
            ]),
            Section::make('Top of the page')->columnSpanFull()->collapsible()->schema([
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('hero_media_id')->label('Image')->helperText('Shown on the region card of the activity page and beside the introduction, cropped to 3:2 (for example 1200 × 800 px).'),
                Textarea::make('intro')->label('Short introduction')->rows(3)->helperText('One or two sentences. Also the line on the region card.'),
                RichEditor::make('body')->label('More text (shown after "Read more")'),
            ]),
            Section::make('Trips')->columnSpanFull()->collapsible()->schema([
                TextInput::make('trips_heading')->label('Heading')->placeholder('All Everest Region Treks')
                    ->helperText('The trips of this region are the published trips with this region ticked in the trip editor (Basics), six at first with a "Show more trips" button.'),
            ]),
            Section::make('Text with headings')->columnSpanFull()->collapsible()->collapsed()->schema([
                TextInput::make('content_heading')->label('Main heading')->placeholder('Everest Region Treks: what to know'),
                Repeater::make('content')->label('Blocks')->defaultItems(0)->addActionLabel('Add a block')->reorderable()->collapsible()->collapsed()
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)
                    ->schema([TextInput::make('title')->required()->maxLength(120), RichEditor::make('text')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')]),
            ]),
            Section::make('FAQs')->columnSpanFull()->collapsible()->collapsed()->schema([
                Repeater::make('faqs')->hiddenLabel()->defaultItems(0)->addActionLabel('Add a question')->reorderable()->collapsible()->collapsed()->maxItems(20)
                    ->itemLabel(fn (array $state) => $state['question'] ?? null)
                    ->schema([TextInput::make('question')->required()->maxLength(200), Textarea::make('answer')->required()->rows(3)->maxLength(2000)]),
            ]),
            Section::make('Search engines')->columns(2)->columnSpanFull()->collapsible()->collapsed()->schema([
                \App\Filament\Support\Seo::title('seo.title'),
                \App\Filament\Support\Seo::description('seo.description', 2),
            ]),
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\ImageColumn::make('image'),
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('trips_count')->counts('trips')->label('Trips')
            ])
            ->filters([
                \Filament\Tables\Filters\TrashedFilter::make(),
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make(), \Filament\Actions\EditAction::make()->slideOver()->modalWidth('5xl'), \App\Filament\Resources\Regions\RegionResource::duplicateAction(), \Filament\Actions\ActionGroup::make(\App\Filament\Support\Trash::rowActions())->label('Trash')->icon('heroicon-o-trash')->color('gray')])
            ->toolbarActions([\App\Filament\Support\Trash::bulkActions()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRegions::route('/'),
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
