<?php

namespace App\Filament\Resources\Destinations\Schemas;

use App\Models\Trip;
use App\Support\IconRegistry;
use App\Support\SlugRule;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/** A destination and its landing page (designed in docs/mockups/destination-bhutan.html). */
class DestinationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Destination')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->required()->live(onBlur: true)->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true)->rule(fn ($record) => SlugRule::for('destination', $record?->id))->helperText('URL: /{slug}/'),
                TextInput::make('deposit_percent')->numeric()->suffix('%')->required()->default(20)->helperText('Default deposit for HBL bookings in this destination.'),
                TextInput::make('sort')->numeric()->default(0),
                Toggle::make('is_active')->default(true),
            ]),

            Section::make('Top of the landing page')->columns(2)->columnSpanFull()->collapsible()->schema([
                CuratorPicker::make('hero_media_id')->label('Hero image')->columnSpanFull()->helperText('Shown beside the introduction, cropped to 3:2 (for example 1200 × 800 px).'),
                Textarea::make('intro')->label('Short introduction')->rows(3)->columnSpanFull()->helperText('One or two sentences under the title.'),
                RichEditor::make('body')->label('More text (shown after "Read more")')->columnSpanFull(),
            ]),

            Section::make('Trips')->columns(1)->columnSpanFull()->collapsible()->schema([
                Select::make('featured_trip_ids')->label('Featured trips')->multiple()->searchable()->preload()->columnSpanFull()
                    ->options(fn ($record) => $record ? Trip::where('destination_id', $record->id)->orderBy('title')->pluck('title', 'id')->all() : [])
                    ->helperText('The trips of "Featured … tours and travel packages", in the order picked. Leave empty to show the first six trips of this destination. The trips of each activity are listed below it automatically (set the activity on the trip).'),
            ]),

            Section::make('Travel guide')->columnSpanFull()->collapsible()->collapsed()->schema([
                RichEditor::make('guide_intro')->label('Introduction')->columnSpanFull()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem'),
                Repeater::make('guide')->label('Topics')->columnSpanFull()->defaultItems(0)->addActionLabel('Add a topic')->reorderable()->collapsible()->collapsed()
                    ->itemLabel(fn (array $state) => \App\Support\InlineText::label($state['title'] ?? null))
                    ->schema([
                        Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon'),
                        RichEditor::make('title')->required()->columnSpanFull()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('2.5rem'),
                        RichEditor::make('text')->required()->columnSpanFull()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem'),
                    ])->columns(2)
                    ->helperText('Leave the list empty to leave out the "travel guide" section.'),
            ]),

            Section::make('FAQs')->columnSpanFull()->collapsible()->collapsed()->schema([
                Repeater::make('faqs')->hiddenLabel()->columnSpanFull()->defaultItems(0)->addActionLabel('Add a question')->reorderable()->collapsible()->collapsed()->maxItems(20)
                    ->itemLabel(fn (array $state) => \App\Support\InlineText::label($state['question'] ?? null))
                    ->schema([RichEditor::make('question')->required()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('2.5rem'), RichEditor::make('answer')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')])
                    ->helperText('Shown at the end of the landing page and sent to search engines as FAQ markup. Leave empty to leave out the section.'),
            ]),

            Section::make('Search engines')->columns(2)->columnSpanFull()->collapsible()->collapsed()->schema([
                \App\Filament\Support\Seo::title('seo.title'),
                \App\Filament\Support\Seo::description('seo.description', 2),
            ]),
        ]);
    }
}
