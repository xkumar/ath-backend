<?php

namespace App\Filament\Resources\Activities\Schemas;

use App\Support\SlugRule;
use App\Models\Region;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Activity')->columns(2)->columnSpanFull()->schema([
                Select::make('destination_id')->relationship('destination', 'name')->required()->preload(),
                TextInput::make('name')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->rule(fn ($record) => SlugRule::for('activity', $record?->id))->helperText('URL: /{slug}/ e.g. trekking-in-nepal'),
                TextInput::make('sort')->numeric()->default(0),
                Toggle::make('is_active')->default(true),
            ]),

            Section::make('Top of the landing page')->columns(2)->columnSpanFull()->collapsible()->schema([
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('hero_media_id')->label('Hero image')->columnSpanFull()->helperText('Shown beside the introduction, cropped to 3:2 (for example 1200 × 800 px).'),
                Textarea::make('intro')->label('Short introduction')->rows(3)->columnSpanFull()->helperText('One or two sentences under the title.'),
                RichEditor::make('body')->label('More text (shown after "Read more")')->columnSpanFull(),
            ]),

            Section::make('Regions')->columns(2)->columnSpanFull()->collapsible()->schema([
                Select::make('region_ids')->label('Regions listed on the page')->multiple()->searchable()->preload()->columnSpanFull()
                    ->options(fn () => Region::orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('In the order picked. Each region shows its number of trips of this activity (a region without trips is left out). Leave empty for an activity without regions: the section is left out.'),
                TextInput::make('regions_heading')->label('Heading')->placeholder('Trekking regions in Nepal'),
                TextInput::make('regions_intro')->label('Line under the heading')->placeholder('Pick a region to see all of its treks.'),
            ]),

            Section::make('Trips')->columnSpanFull()->collapsible()->schema([
                TextInput::make('trips_heading')->label('Heading')->placeholder('All trekking trips in Nepal')
                    ->helperText('All published trips whose activity is this one are listed, six at first with a "Show more trips" button.'),
            ]),

            Section::make('Text with headings')->columnSpanFull()->collapsible()->collapsed()->schema([
                TextInput::make('content_heading')->label('Main heading')->placeholder('Trekking in Nepal: what to know'),
                Repeater::make('content')->label('Blocks')->defaultItems(0)->addActionLabel('Add a block')->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state) => \App\Support\InlineText::label($state['title'] ?? null))
                    ->schema([RichEditor::make('title')->required()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('2.5rem'), RichEditor::make('text')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')])
                    ->helperText('Shown in two columns before the FAQs. Leave empty to leave the section out.'),
            ]),

            Section::make('FAQs')->columnSpanFull()->collapsible()->collapsed()->schema([
                Repeater::make('faqs')->hiddenLabel()->columnSpanFull()->defaultItems(0)->addActionLabel('Add a question')->reorderable()->collapsible()->collapsed()->maxItems(20)
                    ->itemLabel(fn (array $state) => \App\Support\InlineText::label($state['question'] ?? null))
                    ->schema([RichEditor::make('question')->required()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('2.5rem'), RichEditor::make('answer')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')])
                    ->helperText('Shown at the end of the page and sent to search engines as FAQ markup.'),
            ]),

            Section::make('Search engines')->columns(2)->columnSpanFull()->collapsible()->collapsed()->schema([
                \App\Filament\Support\Seo::title('seo.title'),
                \App\Filament\Support\Seo::description('seo.description', 2),
            ]),
        ]);
    }
}
