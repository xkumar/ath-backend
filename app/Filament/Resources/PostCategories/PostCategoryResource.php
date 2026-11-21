<?php

namespace App\Filament\Resources\PostCategories;

use App\Filament\Resources\PostCategories\Pages\ManagePostCategories;
use App\Models\PostCategory;
use BackedEnum;
use UnitEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PostCategoryResource extends Resource
{
    protected static ?string $model = PostCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 4;

    public static function form(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(2)->components([
            \Filament\Forms\Components\TextInput::make('name')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', \Illuminate\Support\Str::slug($state)))->helperText('The label on article cards and the chips of the blog.'),
            \Filament\Forms\Components\TextInput::make('slug')->required()->unique(ignoreRecord: true)->helperText('URL: /category/{slug}/ (changing it makes a 301 from the old address)'),
            \Filament\Forms\Components\TextInput::make('sort')->numeric()->default(0),
            \Filament\Forms\Components\Toggle::make('has_page')->label('Has its own page')->live()->default(false)->inline(false)
                ->helperText('On: /category/{slug}/ shows this category\'s articles and it is one of the chips of the blog. Off: that address goes to the blog.'),
            \Filament\Schemas\Components\Section::make('Category page')->columnSpanFull()->columns(2)->visible(fn ($get) => (bool) $get('has_page'))->schema([
                \Filament\Forms\Components\TextInput::make('title')->label('Page title (H1)')->maxLength(150)->helperText('Leave empty to use the name.'),
                \Filament\Forms\Components\Select::make('trip_id')->label('Related trip')->relationship('trip', 'title')->searchable()->preload()->helperText('Shows a "Trek this route" card with the trip.'),
                \Filament\Forms\Components\Textarea::make('intro')->label('Intro text')->rows(3)->maxLength(600)->columnSpanFull(),
                \Filament\Forms\Components\TextInput::make('seo.title')->label('SEO title')->helperText('Empty: "{title} | Ace the Himalaya Blog".'),
                \Filament\Forms\Components\Textarea::make('seo.description')->label('SEO description')->rows(2)->helperText('Empty: the intro text.'),
                \Filament\Forms\Components\Toggle::make('seo.noindex')->label('Keep out of search engines')->helperText('For a category with only one or two articles.'),
            ]),
        ]);
    }

    public static function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                \Filament\Tables\Columns\TextColumn::make('name')->searchable(),
                \Filament\Tables\Columns\TextColumn::make('slug'),
                \Filament\Tables\Columns\TextColumn::make('posts_count')->counts('posts')->label('Articles'),
                \Filament\Tables\Columns\IconColumn::make('has_page')->label('Own page')->boolean(),
            ])
            ->filters([
            ])
            ->recordActions([\App\Filament\Actions\ViewOnSite::make()->visible(fn ($record) => (bool) $record->has_page), \Filament\Actions\EditAction::make(), \App\Filament\Resources\PostCategories\PostCategoryResource::duplicateAction()])
            ->toolbarActions([\Filament\Actions\BulkActionGroup::make([\Filament\Actions\DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePostCategories::route('/'),
        ];
    }

    /** The "Duplicate" button: copies the record with what belongs to it (lists and edit page). */
    public static function duplicateAction(): \Filament\Actions\ReplicateAction
    {
        return \App\Filament\Actions\DuplicateRecord::make();
    }
}
