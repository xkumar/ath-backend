<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Support\PageTemplates\PageTemplates;
use App\Support\SlugRule;
use Filament\Forms\Components\{DateTimePicker, Select, Textarea, TextInput};
use Filament\Schemas\Components\{Grid, Group, Section};
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        $templates = collect(PageTemplates::ALL)->map(fn ($class, $key) => Group::make($class::fields())
            ->columns(2)->columnSpanFull()->visible(fn ($get) => ($get('template') ?: 'default') === $key));

        return $schema->columns(1)->components([
            Section::make('Page')->columns(2)->schema([
                TextInput::make('title')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->rule(fn ($record) => SlugRule::for('page', $record?->id))->helperText('URL: /{slug}/ e.g. about-us'),
                Select::make('template')->options(PageTemplates::options())->required()->default('default')->live()->helperText('The layout of the page. The fields below change with the template.'),
                Select::make('status')->options(['draft' => 'Draft', 'published' => 'Published'])->required()->default('draft'),
                DateTimePicker::make('published_at')->native(false)->helperText('Optional: the page goes live at this time.'),
            ]),
            Section::make('Content')->description('Everything shown on this page.')->schema($templates->values()->all()),
            Section::make('Search engines')->collapsed()->columns(1)->schema([
                \App\Filament\Support\Seo::title('seo.title'),
                \App\Filament\Support\Seo::description('seo.description', 2),
                \Filament\Forms\Components\Toggle::make('seo.noindex')->label('Hide from search engines'),
            ]),
        ]);
    }
}
