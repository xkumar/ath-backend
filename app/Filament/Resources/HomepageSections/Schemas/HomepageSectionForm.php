<?php

namespace App\Filament\Resources\HomepageSections\Schemas;

use App\Support\SlugRule;
use Filament\Forms\Components\{DateTimePicker, FileUpload, KeyValue, Repeater, RichEditor, Select, Textarea, TextInput, Toggle};
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class HomepageSectionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->options(['hero' => 'Hero (video, title, search, trust bar)', 'trip_tabs' => 'Trip tabs ("Find your next adventure")', 'founder' => 'About us ("Your Trusted Partner")', 'credentials' => 'Credentials (Best of the Best, Travelife...)', 'testimonials' => 'Testimonials (reviews by source)', 'video_reviews' => 'Video reviews ("They Aced It!")', 'why_ace' => 'Why Ace', 'destinations' => 'Destination tiles', 'activities' => 'Activity tiles', 'comparison' => 'Trip comparison block', 'country_rails' => 'Best of Bhutan / Best of Tibet', 'faq' => 'FAQ', 'expert' => 'Speak to an Expert', 'community' => 'Community support (Sambhav Nepal)', 'blog' => 'Latest blog posts'])->required()->live()->disabled(fn ($record) => $record !== null)->dehydrated(),
            Toggle::make('is_active')->default(true)->label('Shown on the home page'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.title')->label('Title (H1)')->default('Premier Trekking Company in Nepal')->columnSpanFull(),
                TextInput::make('data.subtitle')->label('Subheading')->columnSpanFull()->helperText('Put **two stars** around the words that should be bold and gold, e.g. **Experience the Difference** with local Himalayan experts since 2006.'),
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('data.video_media')->label('Background video from the media library')->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(20480)->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb'])
                    ->helperText('Choose an MP4 or WebM from the media library (upload it there first: Website > Media library). About 2-3 MB plays best.'),
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('data.video_mobile_media')->label('Lighter mobile video from the media library')->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(20480)->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb'])
                    ->helperText('Optional: a smaller video for phones.'),
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('data.poster')->label('Poster image')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb']),
                TextInput::make('data.search_placeholder')->default('Search trips'),
                Repeater::make('data.trust')->label('Trust bar (4 items)')->defaultItems(0)->collapsible()->columnSpanFull()->addActionLabel('Add')->schema([
                    TextInput::make('value')->required()->placeholder('19 Years+'),
                    TextInput::make('label')->required()->placeholder('Experience'),
                    Select::make('icon')->options(fn () => \App\Support\IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon')
                        ->helperText('Any icon of Website > Icons: type to search, or pick from its group.'),
                ])
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'hero'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->default('Find your next adventure')->columnSpanFull(),
                TextInput::make('data.subheading')->placeholder('Hand-picked treks, climbs and tours, led by local experts.')->columnSpanFull(),
                Repeater::make('data.tabs')->label('Tabs')->defaultItems(0)->collapsible()->columnSpanFull()->addActionLabel('Add')->schema([
                    TextInput::make('label')->required()->placeholder('Best Sellers for 2026'),
                    Select::make('icon')->options(['best' => 'Star', 'lux' => 'Diamond', 'peak' => 'Summit flag', 'short' => 'Clock', 'bhutan' => 'Temple'])->default('best'),
                    Select::make('trip_ids')->label('Trips in this tab (in order)')->multiple()->options(fn () => \App\Models\Trip::orderBy('title')->pluck('title','id'))->searchable()->columnSpanFull(),
                ])
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'trip_tabs'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->label('Heading')->default('Your Trusted Partner for Himalayan Treks & Tours')->columnSpanFull(),
                RichEditor::make('data.body')->label('Text')->columnSpanFull()
                    ->toolbarButtons([['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                    ->helperText('Shown cut short with a "Read more" button, but the whole text stays in the page. Use a heading (H3) for each question you answer.'),
                TextInput::make('data.youtube_url')->label('Video link (YouTube)')->url()->helperText('The picture of the video is taken from YouTube automatically.'),
                TextInput::make('data.video_label')->label('Video button text')->placeholder('Watch our story'),
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('data.photo_group')->label('Photo 1 (group)')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb'])->helperText('The description of the picture comes from the media library.'),
                \Awcodes\Curator\Components\Forms\CuratorPicker::make('data.photo_team')->label('Photo 2 (team)')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb']),
                TextInput::make('data.link_label')->label('Link text')->placeholder('Read more about us'),
                TextInput::make('data.link_url')->label('Link address')->placeholder('/about-us/'),
                \Filament\Forms\Components\Placeholder::make('note')->label('')->content('The awards and certificates row at the bottom of this block comes from the "Credentials" section (Trust items of kind Credential badge).')->columnSpanFull(),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'founder'),
            \Filament\Schemas\Components\Group::make([
                Repeater::make('data.items')->label('Awards and certificates (a row under the About block)')->defaultItems(0)->reorderable()->collapsible()->columnSpanFull()->addActionLabel('Add')
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        \Awcodes\Curator\Components\Forms\CuratorPicker::make('image')->label('Image')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--thumb'])->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--cred']),
                        TextInput::make('title')->required(),
                        // not named 'text': the Community section has a rich editor of that name under the same data.items, and the two clash
                        Textarea::make('description')->rows(2),
                        TextInput::make('link')->label('Link (opens in a new tab)')->url()->placeholder('https://...'),
                    ]),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'credentials'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->columnSpanFull(),
                TextInput::make('data.subheading')->placeholder('Real reviews from the platforms travellers trust.')->columnSpanFull(),
                TextInput::make('data.max_per_carousel')->label('Most reviews per source')->numeric()->default(12),
                \Filament\Schemas\Components\Section::make('Review sites to show')->description('Switch a site off to leave its reviews out of the home page and the Customer reviews page (its cards, count and filter button too).')->columns(2)->columnSpanFull()->schema([
                    \Filament\Forms\Components\Toggle::make('data.show_tripadvisor')->label('Tripadvisor')->default(true)->afterStateHydrated(fn ($component) => $component->state(((array) ($component->getRecord()?->data ?? []))['show_tripadvisor'] ?? true)),
                    \Filament\Forms\Components\Toggle::make('data.show_google')->label('Google')->default(true)->afterStateHydrated(fn ($component) => $component->state(((array) ($component->getRecord()?->data ?? []))['show_google'] ?? true)),
                    \Filament\Forms\Components\Toggle::make('data.show_trustpilot')->label('Trustpilot')->default(true)->afterStateHydrated(fn ($component) => $component->state(((array) ($component->getRecord()?->data ?? []))['show_trustpilot'] ?? true)),
                    \Filament\Forms\Components\Toggle::make('data.show_exped')->label('Exped Review')->default(true)->afterStateHydrated(fn ($component) => $component->state(((array) ($component->getRecord()?->data ?? []))['show_exped'] ?? true)),
                ]),
                \Filament\Forms\Components\Placeholder::make('note')->label('')->content('Reviews are managed under Reviews & Trust > Reviews. Tick "Show on the home page" on a review to include it. Review counts and profile links are in Site settings.')->columnSpanFull(),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'testimonials'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->default('They Aced It!')->columnSpanFull(),
                TextInput::make('data.subheading')->placeholder('Hear what our travelers have to say about their experience with Ace the Himalaya.')->columnSpanFull(),
                TextInput::make('data.count')->label('How many videos to show')->numeric()->default(20)->minValue(1)->maxValue(40),
                \Filament\Forms\Components\Placeholder::make('note')->label('')->content('The videos are managed under Reviews & Trust > Video Reviews, newest order as set there.')->columnSpanFull(),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'video_reviews'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.eyebrow')->label('Small line above the heading')->default('Why Ace?'),
                TextInput::make('data.heading')->label('Heading')->default('Why choose Ace the Himalaya'),
                Textarea::make('data.intro')->label('Introduction')->rows(3)->columnSpanFull(),
                TextInput::make('data.link_label')->label('Link text')->placeholder('Find out more'),
                TextInput::make('data.link_url')->label('Link address')->placeholder('/why-ace/'),
                Repeater::make('data.points')->label('Points')->defaultItems(0)->collapsible()->columnSpanFull()->addActionLabel('Add')->schema([
                    TextInput::make('title')->required(),
                    Select::make('icon')->label('Illustration')->options(['mountain'=>'Mountain and flag','shield'=>'Shield','tag'=>'Price tag','users'=>'People','heart'=>'Heart','check'=>'Check mark'])->default('check'),
                    Textarea::make('text')->rows(3)->columnSpanFull(),
                ])
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'why_ace'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->columnSpanFull(),
                Textarea::make('data.intro')->rows(2)->columnSpanFull(),
                Repeater::make('data.tiles')->label('Destination tiles (drag to reorder)')->reorderable()->itemLabel(fn (array $state): ?string => \App\Models\Destination::find($state['destination_id'] ?? null)?->name)->defaultItems(0)->collapsible()->columnSpanFull()->addActionLabel('Add')
                    ->helperText('Leave the list empty to show every destination that has a hero image. The trip count and the activities shown on a tile come from the destination itself.')
                    ->schema([
                        Select::make('destination_id')->label('Destination')->options(fn () => \App\Models\Destination::orderBy('sort')->orderBy('name')->pluck('name', 'id'))->searchable()->required(),
                        \Awcodes\Curator\Components\Forms\CuratorPicker::make('image')->label('Tile image')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--tile'])
                            ->helperText('Leave empty to use the destination\'s hero image.'),
                    ]),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'destinations'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->default('Explore by Activity'),
                TextInput::make('data.intro')->label('Subheading')->placeholder('Treks, climbs, tours and festivals. Choose how you want to experience the Himalayas.'),
                Repeater::make('data.tiles')->label('Activity tiles (drag to reorder)')->reorderable()->itemLabel(fn (array $state): ?string => ($state['label'] ?? null) ?: (\App\Models\Activity::find($state['activity_id'] ?? null)?->name))->defaultItems(0)->collapsible()->columnSpanFull()->addActionLabel('Add')->schema([
                    Select::make('activity_id')->options(fn () => \App\Models\Activity::orderBy('name')->pluck('name','id'))->searchable()->required(),
                    TextInput::make('label')->placeholder('Optional shorter name, e.g. Trekking'),
                    \Awcodes\Curator\Components\Forms\CuratorPicker::make('image')->label('Tile image')->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--tile']),
                ])
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'activities'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.eyebrow')->label('Small line above the heading')->placeholder('Everest Base Camp'),
                TextInput::make('data.heading')->label('Heading')->placeholder('Everest Base Camp Popular Options'),
                Textarea::make('data.intro')->label('Introduction')->rows(2)->columnSpanFull(),
                Repeater::make('data.options')->label('Options (one card each)')->defaultItems(0)->reorderable()->collapsible()->columnSpanFull()->addActionLabel('Add an option')->columns(2)
                    ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                    ->helperText('The trip name, days, price and photo come from the trip itself.')
                    ->schema([
                        Select::make('trip_id')->label('Trip')->options(fn () => \App\Models\Trip::orderBy('title')->pluck('title', 'id'))->searchable()->required(),
                        TextInput::make('label')->required()->placeholder('Standard, Fly back, Luxury'),
                        TextInput::make('best_for')->label('Best for'),
                        TextInput::make('badge')->placeholder('Travelers\' Choice'),
                        Repeater::make('items')->label('Included items')->defaultItems(0)->reorderable()->columnSpanFull()->addActionLabel('Add an item')
                            ->table([
                                \Filament\Forms\Components\Repeater\TableColumn::make('Item'),
                                \Filament\Forms\Components\Repeater\TableColumn::make('Include')->width('110px'),
                            ])->schema([
                                TextInput::make('text')->hiddenLabel()->required()->maxLength(200)->placeholder('3-star hotel in Kathmandu'),
                                Toggle::make('included')->default(true),
                            ])
                            ->helperText('An item with "Include" on gets a tick; with it off the item is shown greyed out with a minus, as something this option does not have.'),
                    ]),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'comparison'),
            \Filament\Schemas\Components\Group::make([
                Repeater::make('data.rails')->label('Carousels (drag to reorder)')->defaultItems(0)->reorderable()->collapsible()->itemLabel(fn (array $state): ?string => $state['heading'] ?? null)->columnSpanFull()->addActionLabel('Add')->schema([
                    TextInput::make('heading')->required()->placeholder('Best of Bhutan'),
                    TextInput::make('text')->label('Short text under the heading')->placeholder('Uncover extraordinary voyages with Bhutan\'s incredible adventures.'),
                    Select::make('trip_ids')->label('Trips (in this order)')->multiple()->options(fn () => \App\Models\Trip::orderBy('title')->pluck('title','id'))->searchable()->columnSpanFull(),
                ])
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'country_rails'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.eyebrow')->label('Small line above the heading')->default('FAQ'),
                TextInput::make('data.heading')->label('Heading')->default('Frequently Asked Questions by Travelers'),
                // its own name: two fields on one name make the editor of this one rewrite the introduction of the other sections as an editor document
                RichEditor::make('data.intro_html')->label('Introduction')->columnSpanFull()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('4rem'),
                Repeater::make('data.items')->label('Questions (drag to reorder)')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()->addActionLabel('Add a question')
                    ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                    ->schema([
                        TextInput::make('question')->required()->maxLength(255),
                        RichEditor::make('answer')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('6rem'),
                    ]),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'faq'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->default('Speak to an Expert')->columnSpanFull(),
                Textarea::make('data.text')->rows(3)->columnSpanFull(),
                TextInput::make('data.button_label')->label('Button text')->placeholder('Schedule a Call'),
                \Filament\Forms\Components\Placeholder::make('cal')->label('Button link')->content('Set in Site settings > Schedule a call (Calendly link).'),
                \Filament\Forms\Components\Placeholder::make('n')->label('')->content('The experts (name, photo, country and phone) come from Site settings > Ace Experts, in that order.')->columnSpanFull(),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'expert'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.heading')->default('Blog from the Himalayas'),
                TextInput::make('data.link_label')->label('Link text')->placeholder('View all blogs'),
                TextInput::make('data.count')->numeric()->default(4)->minValue(1)->maxValue(7)->label('Posts to show')->helperText('The newest published post is shown large, the others beside it.'),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'blog'),
            \Filament\Schemas\Components\Group::make([
                TextInput::make('data.eyebrow')->label('Small line above the heading')->default('Community support'),
                TextInput::make('data.heading')->label('Heading')->default('Giving back through Sambhav Nepal'),
                RichEditor::make('data.intro_html')->label('Introduction')->columnSpanFull()->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('4rem'),
                TextInput::make('data.button_label')->label('Yellow button: text')->placeholder('Visit Sambhav Nepal'),
                TextInput::make('data.button_url')->label('Yellow button: link (opens in a new tab)')->placeholder('https://www.sambhavnepal.org/'),
                TextInput::make('data.button2_label')->label('Outline button: text')->placeholder('Community volunteer programs'),
                TextInput::make('data.button2_url')->label('Outline button: link')->placeholder('/nepal/voluntourism-nepal/'),
                Repeater::make('data.photos')->label('Photos (up to 4, in this order)')->defaultItems(0)->reorderable()->maxItems(4)->collapsible()->columnSpanFull()->addActionLabel('Add a photo')->columns(1)
                    ->helperText('Shown as a grid of 3:2 photos next to the introduction. The description of each picture comes from the media library.')
                    ->schema([
                        \Awcodes\Curator\Components\Forms\CuratorPicker::make('image')->label('Photo')->required()->extraFieldWrapperAttributes(['class' => 'ath-pick ath-pick--tile']),
                    ]),
                Repeater::make('data.items')->label('Major works (an icon and a line each; drag to reorder)')->defaultItems(0)->reorderable()->collapsible()->columnSpanFull()->addActionLabel('Add a line')
                    ->itemLabel(fn (array $state): ?string => \Illuminate\Support\Str::limit(strip_tags((string) ($state['text'] ?? '')), 60))
                    ->schema([
                        Select::make('icon')->label('Icon')->options(fn () => collect(\App\Support\IconRegistry::all())->reject(fn ($i) => in_array($i['set'], \App\Support\IconRegistry::IMAGE_SETS, true))
                            ->groupBy('set', true)->mapWithKeys(fn ($g, $set) => [(\App\Support\IconRegistry::SETS[$set] ?? $set) => $g->map(fn ($i) => \App\Support\IconRegistry::option($i))->all()])->all())
                            ->allowHtml()->native(false)->searchable()->default('community-students')->required()
                            ->helperText('Any icon of Website > Icons: type to search. The six "Community" icons are made for this section.'),
                        RichEditor::make('text')->label('Text')->required()->toolbarButtons([['bold'], ['undo', 'redo']])->minHeight('3rem'),
                    ]),
            ])->columnSpanFull()->columns(2)->visible(fn ($get) => $get('type') === 'community'),
        ]);
    }
}
