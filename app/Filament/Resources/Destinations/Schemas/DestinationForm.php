<?php

namespace App\Filament\Resources\Destinations\Schemas;

use App\Models\Trip;
use App\Support\IconRegistry;
use App\Support\SlugRule;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Filament\Forms\Components\Repeater;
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
                Textarea::make('body')->label('More text (shown after "Read more")')->rows(8)->columnSpanFull()->helperText('A blank line starts a new paragraph.'),
            ]),

            Section::make('Trips')->columns(1)->columnSpanFull()->collapsible()->schema([
                Select::make('featured_trip_ids')->label('Featured trips')->multiple()->searchable()->preload()->columnSpanFull()
                    ->options(fn ($record) => $record ? Trip::where('destination_id', $record->id)->orderBy('title')->pluck('title', 'id')->all() : [])
                    ->helperText('The trips of "Featured … tours and travel packages", in the order picked. Leave empty to show the first six trips of this destination. The trips of each activity are listed below it automatically (set the activity on the trip).'),
            ]),

            Section::make('Travel guide')->columnSpanFull()->collapsible()->collapsed()->schema([
                Textarea::make('guide_intro')->label('Introduction')->rows(2)->columnSpanFull(),
                Repeater::make('guide')->label('Topics')->columnSpanFull()->defaultItems(0)->addActionLabel('Add a topic')->reorderable()->collapsible()->collapsed()
                    ->itemLabel(fn (array $state) => $state['title'] ?? null)
                    ->schema([
                        Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon'),
                        TextInput::make('title')->required()->maxLength(120),
                        Textarea::make('text')->required()->rows(4)->maxLength(1200)->columnSpanFull(),
                    ])->columns(2)
                    ->helperText('Leave the list empty to leave out the "travel guide" section.'),
            ]),

            Section::make('FAQs')->columnSpanFull()->collapsible()->collapsed()->schema([
                Repeater::make('faqs')->hiddenLabel()->columnSpanFull()->defaultItems(0)->addActionLabel('Add a question')->reorderable()->collapsible()->collapsed()->maxItems(20)
                    ->itemLabel(fn (array $state) => $state['question'] ?? null)
                    ->schema([TextInput::make('question')->required()->maxLength(200), Textarea::make('answer')->required()->rows(3)->maxLength(2000)])
                    ->helperText('Shown at the end of the landing page and sent to search engines as FAQ markup. Leave empty to leave out the section.'),
            ]),

            Section::make('Search engines')->columns(2)->columnSpanFull()->collapsible()->collapsed()->schema([
                TextInput::make('seo.title')->label('SEO title'),
                Textarea::make('seo.description')->label('SEO description')->rows(2),
            ]),
        ]);
    }
}
