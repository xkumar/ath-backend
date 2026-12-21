<?php

namespace App\Filament\Resources\Trips\Schemas;

use App\Filament\Resources\Trips\Pages\EditTrip;
use App\Support\Options;
use App\Support\FaqSync;
use App\Support\NoticeSync;
use App\Support\PackingSync;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use App\Models\Setting;
use App\Models\Trip;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** One tab per section of the public trip page (/trip/{slug}/). */
class TripForm
{
    public static function configure(Schema $schema): Schema
    {
        // Same order as the trip page: header, photos, overview, itinerary, departures, inclusions,
        // packing, map, FAQs, good to know. Booking & prices follows Departures; SEO (not on the page) comes last.
        $managerTabs = [];
        $page = $schema->getLivewire();
        if ($page instanceof EditTrip) {
            foreach ($page->getCachedRelationManagers() as $key => $class) {
                if ($tab = $page->getRelationManagerTabComponent($key)) {
                    $managerTabs[class_basename(is_string($class) ? $class : $class::class)] = $tab;
                }
            }
        }
        $manager = fn (string $name) => array_values(array_filter([$managerTabs[$name] ?? null]));

        $tabs = [
            self::basics(), self::gallery(), self::overview(),
            self::notes(),
            ...$manager('ItineraryDaysRelationManager'),
            self::booking(),
            ...self::departures($page),
            self::whyBook(),
            self::inclusions(),
            self::packingList(),
            self::map(),
            self::faqs(),
            self::goodToKnow(),
            self::relatedTrips(),
            self::seo(),
        ];

        return $schema->columns(1)->components([
            Tabs::make('Trip')->persistTabInQueryString()->columnSpanFull()->tabs($tabs),
        ]);
    }

    private static function basics(): Tab
    {
        return Tab::make('Basics')->icon('heroicon-o-information-circle')->columns(2)->schema([
            TextInput::make('title')->label('Trip title')->required()->maxLength(255)->live(onBlur: true)->columnSpanFull()
                ->placeholder('Everest Base Camp Trek')
                ->extraInputAttributes(['style' => 'font-size:1.5rem;line-height:2rem;font-weight:600;padding-block:0.625rem'])
                ->helperText('The trip name only. The duration is added automatically ("- 14 Days").')
                ->afterStateUpdated(fn ($state, $set, $get) => $get('slug') ?: $set('slug', Str::slug($state))),
            TextInput::make('slug')->required()->unique(ignoreRecord: true)->columnSpanFull()->live(onBlur: true)->alphaDash(),
            Text::make(function (Get $get) {
                $url = rtrim(config('app.frontend_url'), '/').'/trip/'.($get('slug') ?: 'your-trip').'/';

                return new HtmlString('Live link: <a href="'.e($url).'" target="_blank" rel="noopener" style="text-decoration:underline;color:var(--primary-600)">'.e($url).'</a>');
            })->columnSpanFull()->color('gray'),
            Grid::make(['default' => 1, 'md' => 2])->columnSpanFull()->schema([
                Toggle::make('is_travelers_choice')->label("Travelers' Choice badge")->helperText('The gold award badge next to the title.'),
                Toggle::make('show_tripadvisor')->label('Tripadvisor and Google reviews line')->default(true)
                    ->helperText('The Tripadvisor and Google review counts under the title. The numbers and links are in Site settings.'),
            ]),

            RichEditor::make('summary')->label('Lead sentence')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])
                ->maxLength(400)
                ->minHeight('6rem')->maxHeight('6rem')
                ->helperText('The short intro at the top of the Overview, about 4 lines (400 characters at most).'),

            Select::make('destination_id')->relationship('destination', 'name')->required()->preload()->live()->label('Country / destination'),
            Select::make('activity_id')->label('Main activity (listing page)')->live()->preload()
                ->relationship('activity', 'name', fn ($query, $get) => $get('destination_id') ? $query->where('destination_id', $get('destination_id')) : $query)
                ->helperText('The trip page links to this one, and its breadcrumb uses it.'),
            TextInput::make('activity_label')->label('Activity (shown on the trip page)')->placeholder('Trekking/Hiking')
                ->helperText('Free text for the Activity fact. Empty = the listing page name.'),
            Select::make('moreActivities')->label('Also shown in these activities')->multiple()->preload()
                ->relationship('moreActivities', 'name', fn ($query, $get) => $query
                    ->when($get('destination_id'), fn ($q, $d) => $q->where('destination_id', $d))
                    ->when($get('activity_id'), fn ($q, $a) => $q->where('activities.id', '!=', $a)))
                ->helperText('The trip is also listed on these activity pages.'),
            Select::make('regions')->relationship('regions', 'name')->multiple()->preload()->label('Regions (Everest, Annapurna...)')->columnSpanFull(),

            Select::make('difficulty_level')->label('Difficulty level')->options([1 => '1 of 5', 2 => '2 of 5', 3 => '3 of 5', 4 => '4 of 5', 5 => '5 of 5'])->placeholder('Not set')
                ->helperText('Fills the five coloured bars.'),
            Select::make('difficulty_name')->label('Difficulty name')->placeholder('Not set')
                ->options(fn () => collect(Setting::where('key', 'difficulty_names')->first()?->value ?? [])->mapWithKeys(fn ($n) => [$n => $n])->all())
                ->helperText('The list is managed in Site settings.'),
            Textarea::make('difficulty_note')->rows(3)->columnSpanFull()->helperText('Shown in the difficulty tooltip, e.g. "This trek is strenuous because of the altitude..."'),

            TextInput::make('duration_days')->required()->numeric()->minValue(1)->suffix('days'),
            TextInput::make('max_altitude_m')->numeric()->suffix('m')->helperText('Feet are calculated automatically.'),
            Select::make('best_months')->label('Best season')->multiple()->options(\App\Support\BestSeason::FULL)
                ->default(array_keys(\App\Support\BestSeason::FULL))->columnSpanFull()
                ->helperText('Pick the good months. The trip page shows them as ranges, e.g. Mar – Apr, Sep – Oct. All twelve show as "All year".'),
            TextInput::make('start_place')->label('Start point'),
            TextInput::make('accommodation')->placeholder('Tea House & Hotel'),
            TextInput::make('accommodation_tip')->label('Accommodation tooltip')->maxLength(500)
                ->helperText('Optional. When filled, an info icon with this text appears next to the accommodation.'),
            TextInput::make('meals')->placeholder('Included'),
            TextInput::make('meals_tip')->label('Meals tooltip')->maxLength(500)
                ->helperText('Optional. When filled, an info icon with this text appears next to the meals.'),
            TextInput::make('end_place')->label('End point'),
            CuratorPicker::make('card_image_id')->label('Card photo (lists, menus, home page)')->columnSpanFull(),
        ]);
    }

    private static function overview(): Tab
    {
        return Tab::make('Overview')->icon('heroicon-o-document-text')->schema([
            TextInput::make('highlights_title')->label('Highlights section title')->placeholder('Everest Base Camp Trek highlights')->helperText('Leave empty to use "<trip name> highlights".')->columnSpanFull(),
            RichEditor::make('highlights')->label('Highlights')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                ->helperText('Use a bullet list: each item shows with a tick on the trip page.'),
            TextInput::make('overview_title')->label('Overview section title')->placeholder('Everest Base Camp Trek overview')->helperText('Leave empty to use "<trip name> overview".')->columnSpanFull(),
            RichEditor::make('overview')->label('Overview')->columnSpanFull(),
        ]);
    }

    private static function inclusions(): Tab
    {
        return Tab::make('Inclusions')->icon('heroicon-o-check-circle')->schema([
            TextInput::make('inclusions_title')->placeholder('Inclusions in the EBC trek cost'),
            Repeater::make('inclusion_groups')->label('Inclusion groups')->defaultItems(0)->addActionLabel('Add group')->reorderable()->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        TextInput::make('name')->label('Group')->required()->maxLength(120)->placeholder('Accommodation'),
                        Select::make('icon')->label('Icon')->options(Options::INCLUSION_ICONS)->required()->default('accommodation'),
                    ]),
                    RichEditor::make('items')->label('Includes list')->required()->columnSpanFull()
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                        ->helperText('Use a bullet list: each item shows with a tick.'),
                ]),
            TextInput::make('exclusions_title')->label('Excludes title')->placeholder('Price excludes')->helperText('Leave empty to use "Price excludes".'),
            RichEditor::make('exclusions')->label('Excludes list')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                ->helperText('Use a bullet list: each item shows with a cross.'),
        ]);
    }

    /** The section title, then two inner tabs: group departures (on/off, note, seats, start-date calendar) and the private trip note. */
    private static function departures(mixed $page): array
    {
        if (! $page instanceof EditTrip) {
            return [];
        }
        return [Tab::make('Departures')->icon('heroicon-o-calendar')->schema([
            TextInput::make('departures_title')->label('Section title')->maxLength(160)
                ->placeholder('e.g. Everest Base Camp Trek departures 2027')
                ->helperText('The heading of the Departures section on the trip page. Leave empty to use "[Trip name] departures [years]".'),
            Tabs::make('Departure types')->columnSpanFull()->tabs([
                Tab::make('Group departures')->key('group-departures-tab')->icon('heroicon-o-user-group')->schema([
                    Toggle::make('group_departures')->label('Group departures')->default(true)->live()
                        ->helperText('When on, the trip page shows the group departure note and the dates below. When off, only the Private trip form is shown.'),
                    Grid::make(['default' => 1, 'lg' => 2])->columnSpanFull()->visible(fn (Get $get) => (bool) $get('group_departures'))->schema([
                        RichEditor::make('group_departure_note')->label('Group departure note')->columnSpanFull()
                            ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('4.5rem')
                            ->helperText('Shown above the list of departures.'),
                        TextInput::make('booking_deadline_days')->label('Booking deadline (days)')->numeric()->minValue(0)->maxValue(365)->default(3)->required()->suffix('days before start')
                            ->helperText('A departure is hidden on the trip page, and can no longer be booked, once its start date is less than this many days away. 0 = until the day it starts.'),
                        TextInput::make('min_participants')->label('Minimum number of participants')->numeric()->integer()->minValue(1)->maxValue(14)->default(1)->required()->suffix('travelers')
                            ->helperText('The fewest travelers our own (HBL) booking form accepts for this trip. Bookings through WeTravel are not affected.'),
                    ]),
                    \Filament\Forms\Components\Hidden::make('departure_edits')->default([])->dehydrated(false),
                    \App\Filament\Forms\DepartureCalendar::make('departure_dates')->label('Start dates')->dehydrated(false)->columnSpanFull()
                        ->visible(fn (Get $get) => (bool) $get('group_departures'))
                        ->tripDays(fn (Get $get) => (int) $get('duration_days'))
                        ->existing(fn ($record) => $record
                            ? $record->departures()->where('kind', 'group')->whereDate('start_date', '>=', \App\Support\Dates::today())->get()
                                ->mapWithKeys(fn ($d) => [$d->start_date->toDateString() => ['booked' => (int) $d->seats_booked, 'capacity' => (int) $d->capacity, 'status' => $d->status, 'note' => $d->status_text, 'price' => $d->price_override_cents !== null ? $d->price_override_cents / 100 : null]])->all()
                            : [])
                        ->afterStateHydrated(fn ($component, $record) => $component->state($record
                            ? $record->departures()->where('kind', 'group')->whereDate('start_date', '>=', \App\Support\Dates::today())->orderBy('start_date')->pluck('start_date')->map(fn ($d) => $d->toDateString())->all()
                            : [])),
                ]),
                Tab::make('Private trip')->key('private-trip-tab')->icon('heroicon-o-user')->schema([
                    RichEditor::make('private_note')->label('Private trip note')
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')
                        ->helperText('Shown above the form in the Private trip tab. Leave empty to use the standard text.'),
                    Toggle::make('private_show_dates')->label('Show dates')->default(false)->live()
                        ->helperText('When on, pick the start dates below. The Private trip tab of the trip page shows them, and travellers can book and pay for one online with our own (HBL) booking form.'),
                    Grid::make(['default' => 1, 'lg' => 2])->columnSpanFull()->visible(fn (Get $get) => (bool) $get('private_show_dates'))->schema([
                        TextInput::make('private_booking_deadline_days')->label('Booking deadline (days)')->numeric()->integer()->minValue(0)->maxValue(365)->default(3)->required()->suffix('days before start')
                            ->helperText('A private date is hidden, and can no longer be booked, once its start date is less than this many days away. 0 = until the day it starts.'),
                        TextInput::make('private_min_pax')->label('Minimum number of participants')->numeric()->integer()->minValue(1)->maxValue(14)->default(1)->required()->suffix('travelers')
                            ->helperText('The fewest travelers a private date can be booked for.'),
                    ]),
                    TextInput::make('private_price_cents')->label('Custom Private Trip Price (Optional)')->numeric()->prefix('USD')->suffix('per person')->minValue(0)
                        ->visible(fn (Get $get) => $get('private_show_dates') && ! $get('private_group_pricing'))
                        ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                        ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round($state * 100))
                        ->helperText('For bookings of the private dates below. Leave empty to charge the trip\'s normal price.'),
                    Toggle::make('private_group_pricing')->label('Private Group Discounts')->default(false)->live()->visible(fn (Get $get) => (bool) $get('private_show_dates'))
                        ->helperText('On: the price per person of a private trip depends on the group size (list below). Off: one price for everyone (the Custom Private Trip Price above).'),
                    self::tierTable(Repeater::make('private_price_tiers'), 'private_price_tiers')->label('Private trip price per person by group size')
                        ->visible(fn (Get $get) => $get('private_show_dates') && $get('private_group_pricing'))
                        ->helperText('Leave the list empty to charge the trip\'s normal prices.'),
                    \App\Filament\Forms\DepartureCalendar::make('private_dates')->label('Private trip start dates')->dehydrated(false)->columnSpanFull()
                        ->withoutList()
                        ->visible(fn (Get $get) => (bool) $get('private_show_dates'))
                        ->tripDays(fn (Get $get) => (int) $get('duration_days'))
                        ->existing(fn ($record) => $record
                            ? $record->departures()->where('kind', 'private')->whereDate('start_date', '>=', \App\Support\Dates::today())->get()
                                ->mapWithKeys(fn ($d) => [$d->start_date->toDateString() => ['booked' => (int) $d->seats_booked, 'capacity' => (int) $d->capacity, 'status' => $d->status, 'note' => $d->status_text, 'price' => null]])->all()
                            : [])
                        ->afterStateHydrated(fn ($component, $record) => $component->state($record
                            ? $record->departures()->where('kind', 'private')->whereDate('start_date', '>=', \App\Support\Dates::today())->orderBy('start_date')->pluck('start_date')->map(fn ($d) => $d->toDateString())->all()
                            : [])),
                ]),
            ]),
        ])];
    }

    /** One tab after Departures: "Why book ... with Nepal's leading trekking agency?" (shown after the "Need help booking" card of the Departures section). */
    private static function whyBook(): Tab
    {
        $buttons = [['bold', 'italic', 'link'], ['clearFormatting'], ['undo', 'redo']];

        return Tab::make('Why book')->icon('heroicon-o-hand-thumb-up')->key('why-book-tab')->schema([
            TextInput::make('why_title')->label('Title')->maxLength(200)->columnSpanFull()
                ->placeholder('Why book the Everest Base Camp Trek with Nepal’s leading trekking agency?')
                ->helperText('The heading of the section. If it is empty but there are points, "Why book the [trip name] with Nepal’s leading trekking agency?" is used. Leave the whole tab empty to show no such section on this trip.'),
            Repeater::make('why_points')->label('Points')->defaultItems(0)->reorderable()->collapsible()->columnSpanFull()->addActionLabel('Add a point')->maxItems(12)
                ->itemLabel(fn (array $state): ?string => \Illuminate\Support\Str::limit(trim(strip_tags((string) ($state['text'] ?? ''))), 70) ?: null)
                ->helperText('Each point gets a green tick. They show in two columns on a laptop, in this order.')
                ->schema([
                    RichEditor::make('text')->hiddenLabel()->required()->toolbarButtons($buttons)->minHeight('5rem'),
                ]),
            RichEditor::make('why_note')->label('Highlighted text at the end')->columnSpanFull()->toolbarButtons($buttons)->minHeight('6rem')
                ->helperText('Shown in a highlighted box after the points. Optional.'),
        ]);
    }

    private static function notes(): Tab
    {
        return Tab::make('Notes')->icon('heroicon-o-clipboard-document-list')->schema([
            \Filament\Forms\Components\CheckboxList::make('itinerary_notes')->label('Notes shown under the itinerary')
                ->options(\App\Support\ItineraryNotes::options())
                ->descriptions(collect(\App\Support\ItineraryNotes::all())->mapWithKeys(fn ($n) => [$n['id'] => Str::limit(trim(strip_tags($n['text'] ?? '')), 140)])->all())
                ->helperText('The text of these notes is written once in Site settings > Notes and is the same for every trip. Tick the ones that apply to this trip.')
                ->columns(1),
            Repeater::make('custom_notes')->label('Notes for this trip only')->defaultItems(0)->addActionLabel('Add a note')->reorderable()->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                ->schema([
                    TextInput::make('title')->required()->maxLength(120),
                    RichEditor::make('text')->label('Text')->required()->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('8rem'),
                ])->helperText('These show under the itinerary after the ticked notes above.'),
        ]);
    }

    /** The categories from Site settings, plus any category a trip already uses. */
    private static function packingCategories(?Trip $trip): array
    {
        $list = collect((array) (Setting::where('key', 'packing_categories')->first()?->value ?? []))->map(fn ($c) => is_array($c) ? ($c['name'] ?? '') : $c)->filter()->values()->all();   // each is a name (older) or {name, icon}
        $used = $trip ? $trip->packingItems()->reorder()->distinct()->pluck('category')->all() : [];

        return collect($list)->merge($used)->unique()->mapWithKeys(fn ($c) => [$c => $c])->all();
    }

    /**
     * "Edit ..." button in the header of each repeater row, opening one rich text editor in a pop-up.
     * A rich text editor on every row of a long list (83 FAQs, 57 packing items...) made the page weigh 13 MB and take
     * 10 seconds to open. The row keeps its text in a hidden field; only this single pop-up editor exists.
     */
    private static function editTextAction(string $field, string $label, ?array $buttons = null, ?int $maxLength = null, string $height = '12rem'): \Filament\Actions\Action
    {
        $editor = RichEditor::make($field)->label($label)->minHeight($height);
        if ($buttons) {
            $editor->toolbarButtons([$buttons, ['undo', 'redo']])->maxHeight($height);
        }
        if ($maxLength) {
            $editor->maxLength($maxLength)->helperText("One line, {$maxLength} characters at most.");
        }

        return \Filament\Actions\Action::make('edit'.ucfirst($field))->label('Edit '.strtolower($label))->icon('heroicon-o-pencil-square')
            ->modalHeading('Edit '.strtolower($label))->modalWidth('4xl')->modalSubmitActionLabel('Done')
            ->fillForm(fn (array $arguments, Repeater $component) => [$field => $component->getRawState()[$arguments['item']][$field] ?? null])
            ->schema([$editor])
            ->action(function (array $arguments, array $data, Repeater $component) use ($field) {
                $state = $component->getRawState();
                $state[$arguments['item']][$field] = $data[$field] ?? null;
                $component->rawState($state);
            });
    }

    /** Marks a row whose rich text is still empty, so it is easy to find in a collapsed list. */
    private static function emptyMark(array $state, string $field): string
    {
        return filled(trim(strip_tags((string) ($state[$field] ?? '')))) ? '' : '  (empty)';
    }

    /** One tab: the text above the list, then a repeater of items (category, name, quantity, short description). */
    private static function packingList(): Tab
    {
        return Tab::make('Packing list')->icon('heroicon-o-shopping-bag')->key('packing-tab')->schema(fn (Schema $schema): Schema => $schema->lazyLoaded()->components([
            RichEditor::make('packing_intro')->label('Packing list intro')
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('12rem')->maxHeight('12rem')
                ->helperText('The text above the packing list, about 8 lines.'),
            // categories first: pick the category once, then repeat name, quantity and short description inside it
            Repeater::make('packingGroups')->label('Packing categories')
                ->afterStateHydrated(fn ($component, $record) => $component->state($record ? PackingSync::load($record) : []))
                ->defaultItems(0)->addActionLabel('Add a category')->reorderable()->collapsible()->collapsed()
                ->expandAllAction(fn (\Filament\Actions\Action $action) => $action->hidden())   // opening everything at once builds every editor of the list and slows the page down
                ->deleteAction(fn (\Filament\Actions\Action $action) => $action->requiresConfirmation()
                    ->modalHeading('Delete this category?')
                    ->modalDescription('The category and all the items in it will be removed when you press Save changes.')
                    ->modalSubmitActionLabel('Delete category'))
                ->itemLabel(fn (array $state): ?string => filled($state['category'] ?? null) ? $state['category'].' ('.count($state['items'] ?? []).')' : null)
                ->helperText('Categories are listed in Site settings > Packing categories. Click a category to open it.')
                ->schema([
                    Select::make('category')->label('Category')->required()->searchable()
                        ->options(fn ($livewire) => self::packingCategories($livewire->getRecord() ?? null)),
                    // a note for this category: shown in the category on the trip page when the switch is on and the note has text
                    Toggle::make('note_on')->label('Packing note')->live()->default(false)->dehydrateStateUsing(fn ($state) => (bool) $state)
                        ->helperText('Switch on to write a note that is shown in this category.'),
                    RichEditor::make('note')->label('Packing note')->columnSpanFull()->visible(fn (Get $get) => (bool) $get('note_on'))
                        ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('7rem')
                        ->helperText('Shown in a highlighted box in this category, under its items. Empty = nothing is shown.'),
\Filament\Schemas\Components\Group::make()->key('packing-items')->schema(fn (Schema $schema): Schema => $schema->lazyLoaded()->components([
                        Repeater::make('items')->label('Items in this category')->defaultItems(1)->addActionLabel('Add an item')->reorderable()->collapsible()
                        ->expandAllAction(fn (\Filament\Actions\Action $action) => $action->hidden())
                        ->itemLabel(fn (array $state): ?string => filled($state['text'] ?? null) ? $state['text'].(filled($state['quantity'] ?? null) ? ' ('.$state['quantity'].')' : '') : null)
                        ->schema([
                            Grid::make(['default' => 1, 'md' => 4])->schema([
                                TextInput::make('text')->label('Item name')->required()->maxLength(255)->columnSpan(['md' => 3]),
                                TextInput::make('quantity')->placeholder('1 pair')->maxLength(40)->columnSpan(['md' => 1]),
                            ]),
                            // the description is written right here (no pop-up), in a rich text editor
                            RichEditor::make('description')->label('Description')->columnSpanFull()
                                ->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('4.5rem')->maxHeight('9rem')->maxLength(500),
                        ]),
                    ])),
                ]),
            RichEditor::make('packing_note')->label('Packing note (highlighted box)')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('10rem')
                ->helperText('Shown in a highlighted box under the packing list: bullet points for the practical details, then a short "Note:" line.'),
        ]));
    }

    /** One tab: FAQ groups (a name you type), each repeating question and answer. */
    private static function faqs(): Tab
    {
        return Tab::make('FAQs')->icon('heroicon-o-question-mark-circle')->key('faqs-tab')->schema(fn (Schema $schema): Schema => $schema->lazyLoaded()->components([
            TextInput::make('faqs_title')->label('Section title')->maxLength(160)
                ->placeholder(fn (Get $get) => 'FAQs for '.($get('title') ?: '[trip name]'))
                ->helperText('The heading of the FAQs section on the trip page. Leave empty to use "FAQs for [trip name]".'),
            Repeater::make('faqGroups')->label('FAQ groups')
                ->afterStateHydrated(fn ($component, $record) => $component->state($record ? FaqSync::load($record) : []))
                ->defaultItems(0)->addActionLabel('Add a group')->reorderable()->collapsible()->collapsed()
                ->deleteAction(fn (\Filament\Actions\Action $action) => $action->requiresConfirmation()
                    ->modalHeading('Delete this group?')
                    ->modalDescription('The group and all the questions in it will be removed when you press Save changes.')
                    ->modalSubmitActionLabel('Delete group'))
                ->itemLabel(fn (array $state): ?string => filled($state['group'] ?? null) ? $state['group'].' ('.count($state['items'] ?? []).')' : null)
                ->helperText('Click a group to open it.')
                ->schema([
                    TextInput::make('group')->label('Group name')->required()->maxLength(120)->placeholder('Trek Cost')
                        ->helperText('Type any name for this group.'),
\Filament\Schemas\Components\Group::make()->key('faq-items')->schema(fn (Schema $schema): Schema => $schema->lazyLoaded()->components([
                        Repeater::make('items')->label('Questions in this group')->defaultItems(1)->addActionLabel('Add a question')->reorderable()->collapsible()
                        ->extraItemActions([self::editTextAction('answer', 'Answer')])
                        ->itemLabel(fn (array $state): ?string => filled($state['question'] ?? null) ? $state['question'].self::emptyMark($state, 'answer') : null)
                        ->schema([
                            TextInput::make('question')->required()->maxLength(500),
                            \Filament\Forms\Components\Hidden::make('answer'),
                        ]),
                    ])),
                ]),
        ]));
    }

    /** One tab: the text above the topics, then a repeater of topics (title + text). */
    private static function goodToKnow(): Tab
    {
        return Tab::make('Good to know')->icon('heroicon-o-light-bulb')->key('good-to-know-tab')->schema(fn (Schema $schema): Schema => $schema->lazyLoaded()->components([
            TextInput::make('good_to_know_title')->label('Section title')->default('Good to know')->placeholder('Good to know')->maxLength(255)
                ->helperText('The heading of this section on the trip page. Leave empty to use "Good to know".'),
            RichEditor::make('good_to_know_intro')->label('Good to know intro')
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('4.5rem')->maxHeight('4.5rem')
                ->helperText('The text above the topics, about 3 lines.'),
            Repeater::make('goodItems')->label('Topics')
                ->afterStateHydrated(fn ($component, $record) => $component->state($record ? NoticeSync::load($record) : []))
                ->defaultItems(0)->addActionLabel('Add a topic')->reorderable()->collapsible()->collapsed()
                ->deleteAction(fn (\Filament\Actions\Action $action) => $action->requiresConfirmation()
                    ->modalHeading('Delete this topic?')
                    ->modalDescription('The topic will be removed when you press Save changes.')
                    ->modalSubmitActionLabel('Delete topic'))
                ->extraItemActions([self::editTextAction('body', 'Text')])
                ->itemLabel(fn (array $state): ?string => filled($state['title'] ?? null) ? $state['title'].self::emptyMark($state, 'body') : null)
                ->helperText('Click a topic to open it, then use "Edit text" to write it.')
                ->schema([
                    TextInput::make('title')->label('Question or topic')->required()->maxLength(255),
                    \Filament\Forms\Components\Hidden::make('body'),
                ]),
        ]));
    }

    /** One tab of extras: the "Download PDF" button and the trips of the "Other Similar Trips" row. */
    private static function relatedTrips(): Tab
    {
        return Tab::make('Extras')->icon('heroicon-o-link')->key('extras-tab')->schema([
            Toggle::make('show_pdf')->label('Show Download PDF')->default(true)->columnSpanFull()
                ->helperText('The "Download PDF" button under the price card. Turn it off to hide the button; the PDF itself is then no longer available either.'),
            TextInput::make('related_title')->label('Section title')->placeholder('Other Similar Trips')->maxLength(120)->columnSpanFull()
                ->helperText('The title above the row of trips. Leave empty to use "Other Similar Trips".'),
            Select::make('relatedTripIds')->label('Trips shown in "Other Similar Trips"')->multiple()->searchable()->preload()->maxItems(12)->visible(fn ($record) => (bool) $record?->exists)
                ->options(fn ($record) => \App\Models\Trip::when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->orderBy('title')->get()
                    ->mapWithKeys(fn ($t) => [$t->id => $t->title.($t->status === 'published' ? '' : ' (draft)')])->all())
                ->afterStateHydrated(fn ($component, $record) => $component->state($record ? $record->relatedTrips()->orderBy('related_trips.sort')->pluck('trips.id')->all() : []))
                ->helperText('Pick up to 12, in the order they should appear. Only published trips are shown on the site. Leave this empty and the page picks trips of the same destination by itself.'),
        ]);
    }

    private static function map(): Tab
    {
        return Tab::make('Map & video')->icon('heroicon-o-globe-alt')->columns(2)->schema([
            CuratorPicker::make('map_image_id')->label('Trip map')->columnSpanFull()
                ->helperText('Add the map once. It is shown on the trip page and visitors can download this same map.'),
            \Filament\Schemas\Components\Actions::make([
                \Filament\Actions\Action::make('generateElevation')->label('Generate from itinerary')->icon('heroicon-o-sparkles')->color('gray')
                    ->visible(fn ($livewire) => (bool) ($livewire->getRecord()?->exists))
                    ->requiresConfirmation(fn ($livewire) => ! empty($livewire->data['elevation_profile'] ?? []))
                    ->action(function (\Filament\Schemas\Components\Utilities\Set $set, $livewire) {
                        $points = \App\Support\ElevationProfile::fromItinerary($livewire->getRecord());
                        if (! $points) {
                            \Filament\Notifications\Notification::make()->warning()->title('No altitudes found')
                                ->body('Add "Max. altitude" places to the days in the Itinerary tab first.')->send();

                            return;
                        }
                        $set('elevation_profile', $points);
                        \Filament\Notifications\Notification::make()->success()->title(count($points).' points generated')
                            ->body('Press Save changes to keep them.')->send();
                    }),
            ])->columnSpanFull(),
            Repeater::make('elevation_profile')->label('Elevation profile points')->defaultItems(0)->columnSpanFull()->addActionLabel('Add point')
                ->table([
                    \Filament\Forms\Components\Repeater\TableColumn::make('Day'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Place'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Altitude (m)'),
                ])->schema([
                    TextInput::make('day')->placeholder('Day 3'),
                    TextInput::make('label')->required(),
                    TextInput::make('altitude_m')->numeric()->required(),
                ])->helperText('In walking order. Use "Generate from itinerary" to fill these from the altitudes of each day. Feet are calculated for the m/ft toggle.'),
            \Filament\Forms\Components\Toggle::make('show_distance')->label('Show distance')->columnSpanFull()->live()
                ->helperText('On: a table under the elevation profile lists every day with its start and end location, distance, duration and max. altitude, and the total distance. The section is titled "[trip name] distance".'),
            \Filament\Schemas\Components\Actions::make([
                \Filament\Actions\Action::make('generateDistance')->label('Generate from itinerary')->icon('heroicon-o-sparkles')->color('gray')
                    ->visible(fn ($livewire) => (bool) ($livewire->getRecord()?->exists))
                    ->requiresConfirmation(fn ($livewire) => ! empty($livewire->data['distance_table'] ?? []))
                    ->action(function (\Filament\Schemas\Components\Utilities\Set $set, $livewire) {
                        $rows = \App\Support\DistanceTable::fromItinerary($livewire->getRecord());
                        if (! $rows) {
                            \Filament\Notifications\Notification::make()->warning()->title('No itinerary days found')->body('Add the days in the Itinerary tab first.')->send();

                            return;
                        }
                        $set('distance_table', $rows);
                        \Filament\Notifications\Notification::make()->success()->title(count($rows).' days generated')->body('Check the places, then press Save changes to keep them.')->send();
                    }),
            ])->columnSpanFull()->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('show_distance')),
            Repeater::make('distance_table')->label('Distance table')->defaultItems(0)->columnSpanFull()->addActionLabel('Add a row')->reorderable()
                ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => (bool) $get('show_distance'))
                ->table([
                    \Filament\Forms\Components\Repeater\TableColumn::make('Day'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Start'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('End'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Distance (km)'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Duration'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Max. altitude (m)'),
                ])->schema([
                    TextInput::make('day')->required()->placeholder('Day 3'),
                    TextInput::make('start'),
                    TextInput::make('end'),
                    TextInput::make('distance_km')->numeric()->minValue(0)->step(0.1),
                    TextInput::make('duration')->placeholder('5-6 hrs'),
                    TextInput::make('altitude_m')->numeric()->minValue(0),
                ])->helperText('Use "Generate from itinerary" to fill these from the days (start is the place of the night before, end is the overnight place). Everything can be edited. Left empty, the table is generated from the itinerary automatically.'),
            TextInput::make('video_url')->label('YouTube URL')->url(),
            TextInput::make('video_title'),
        ]);
    }

    private static function gallery(): Tab
    {
        return Tab::make('Photos')->icon('heroicon-o-photo')->schema([
            CuratorPicker::make('galleryMedia')->label('Gallery (the first photo is the main one; drag to reorder)')->multiple()->relationship('galleryMedia', 'id')->orderColumn('sort')->columnSpanFull(),
        ]);
    }

    private static function booking(): Tab
    {
        return Tab::make('Booking & prices')->icon('heroicon-o-banknotes')->columns(2)->schema([
            Select::make('booking_provider')->options(Options::PROVIDER)->placeholder('None')->default('wetravel')->live(),
            TextInput::make('wetravel_ref')->label('WeTravel trip ID')->placeholder('66225435')->live(onBlur: true)->visible(fn ($get) => $get('booking_provider') === 'wetravel')->required(fn ($get) => $get('booking_provider') === 'wetravel')->validationMessages(['required' => 'Enter the WeTravel trip ID when the booking provider is WeTravel.'])
                ->helperText(fn (Get $get) => ($id = preg_replace('/\D/', '', (string) $get('wetravel_ref'))) !== '' ? new \Illuminate\Support\HtmlString('<a href="https://www.wetravel.com/itinerary_builder/'.e($id).'#/builder/trip-basics" target="_blank" rel="noopener" style="text-decoration:underline;color:var(--primary-600);font-weight:500">Open WeTravel</a>') : null),
            Toggle::make('group_pricing')->label('Group Price')->live()->default(true)->columnSpanFull()
                ->helperText('On: the price per person depends on the group size (list below). Off: one Trip Price for everyone.'),
            TextInput::make('price_cents')->label('Trip Price')->numeric()->prefix('USD')->suffix('per person')->minValue(0)
                ->visible(fn (Get $get) => ! $get('group_pricing'))
                ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round($state * 100))
                ->helperText('Used on the trip card, the price card and for bookings, whatever the group size. Leave empty to show "Price on request".'),
            TextInput::make('price_note')->label('Price Card Note')->maxLength(300)->columnSpanFull()
                ->placeholder('Group departures on fixed dates. Price is per person, based on group size.')
                ->helperText('A short plain-text note in the price card, under the group discount list. Leave empty to show no text there.'),
            self::tierTable(Repeater::make('priceTiers'), 'priceTiers')->visible(fn (Get $get) => (bool) $get('group_pricing'))->relationship(modifyQueryUsing: fn ($query) => $query->whereNull('departure_id'))->label('Price per person by group size'),
            Repeater::make('customAddons')->label('Custom add-ons for this trip')->relationship('customAddons')->orderColumn('sort')->reorderable()->collapsible()->columnSpanFull()
                ->addActionLabel('Add a custom add-on')->defaultItems(0)
                ->itemLabel(fn (array $state) => filled($state['name'] ?? null) ? $state['name'].(filled($state['price_cents'] ?? null) ? ' (USD '.$state['price_cents'].')' : '') : null)
                ->helperText('Add-ons for this trip only. They come first in step 3 of the booking form, before the ones below. The price is charged once for each one the traveler picks, whatever the number of travelers.')
                ->columns(2)->schema([
                    TextInput::make('name')->required()->maxLength(120),
                    TextInput::make('price_cents')->label('Price (each)')->required()->numeric()->prefix('USD')->minValue(0)
                        ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                        ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? 0 : (int) round($state * 100)),
                    TextInput::make('max_qty')->label('Maximum quantity')->numeric()->minValue(1)->placeholder('No limit'),
                    Toggle::make('is_active')->label('Offered')->default(true)->inline(false),
                    Textarea::make('description')->rows(2)->columnSpanFull(),
                ]),
            \Filament\Forms\Components\CheckboxList::make('addons')->label('Add-ons from the Add-ons section')->columnSpanFull()->columns(2)->bulkToggleable()
                ->relationship('addons', 'name', fn ($query) => $query->whereNull('addons.trip_id')->where('addons.is_active', true)->orderBy('addons.sort')->orderBy('addons.id'))
                ->descriptions(fn () => \App\Models\Addon::shared()->where('is_active', true)->get()->mapWithKeys(fn ($a) => [$a->id => 'USD '.rtrim(rtrim(number_format($a->price_cents / 100, 2), '0'), '.').' each'])->all())
                ->helperText(fn () => \App\Models\Addon::shared()->where('is_active', true)->exists()
                    ? 'Only the ticked add-ons appear in step 3 of this trip\'s booking form. Create or edit add-ons under Bookings > Add-ons.'
                    : 'There are no add-ons yet. Create them under Bookings > Add-ons, then tick them here.'),
            Repeater::make('trust_signals')->label('Booking trust signals')->columnSpanFull()->default(['deposit-protection', 'price-lock', 'support-247', 'licensed-guides'])->reorderable()->addActionLabel('Add a trust signal')
                ->simple(Select::make('signal')->required()->options(fn () => collect(Setting::where('key', 'booking_trust_signals')->value('value') ?? [])->pluck('text', 'id')->all())
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()->placeholder('Choose a trust signal'))
                ->helperText('Shown in this order under the Inquire button of the price card. The list itself is managed in Site settings.'),
        ]);
    }

    /** A table of prices per person by group size: From, To, Name, Price and which one is shown as the price. */
    private static function tierTable(Repeater $table, string $name): Repeater
    {
        return $table->defaultItems(0)->columnSpanFull()->addActionLabel('Add price')
                // the group sizes must follow one another: no overlap, no hole, and only the last row open-ended
                ->rules([fn (): \Closure => function (string $attribute, $value, \Closure $fail) {
                    if ($problem = \App\Support\PriceTierCheck::problem((array) $value)) {
                        $fail($problem);
                    }
                }])
                ->table([
                    \Filament\Forms\Components\Repeater\TableColumn::make('From (people)'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('To (people)'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Name (optional)'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Price per person (USD)'),
                    \Filament\Forms\Components\Repeater\TableColumn::make('Display price')->width('130px'),
                ])->schema([
                    TextInput::make('min_pax')->numeric()->required()->minValue(1),
                    TextInput::make('max_pax')->numeric()->placeholder('No limit'),
                    TextInput::make('label')->maxLength(60)->placeholder('e.g. Single occupancy'),
                    TextInput::make('price_cents')->numeric()->required()->prefix('USD')
                        ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                        ->dehydrateStateUsing(fn ($state) => (int) round($state * 100)),
                    // only one price can be the displayed one: switching one on switches the others off
                    Toggle::make('is_display')->inline(false)->hiddenLabel()->live()
                        ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get, $name) {
                            if ($value && collect((array) $get("../../{$name}"))->where('is_display', true)->count() > 1) {
                                $fail('Only one price can be the display price.');
                            }
                        })
                        ->afterStateUpdated(function ($state, $component, Get $get, \Filament\Schemas\Components\Utilities\Set $set) use ($name) {
                            if (! $state) {
                                return;
                            }
                            $me = \Illuminate\Support\Str::afterLast($component->getContainer()->getStatePath(), '.');
                            foreach (array_keys((array) $get("../../{$name}")) as $key) {
                                if ((string) $key !== $me) {
                                    $set("../../{$name}.{$key}.is_display", false);
                                }
                            }
                        }),
                ]);
    }

    private static function seo(): Tab
    {
        return Tab::make('Publishing & SEO')->icon('heroicon-o-magnifying-glass')->columns(2)->schema([
            Select::make('status')->options(Options::TRIP_STATUS)->required()->default('draft'),
            DateTimePicker::make('published_at'),
            \App\Filament\Support\Seo::title('seo.title'),
            \App\Filament\Support\Seo::description('seo.description', 2),
            Toggle::make('seo.noindex')->label('Hide from search engines'),
            TextInput::make('seo.review_count')->label('Review count')->numeric()->integer()->minValue(0)->live(onBlur: true)
                ->helperText('The number of reviews of this trip (all sites together). Search engines get it in the page data (schema) as the review count, always, even when the page lists fewer reviews.'),
            TextInput::make('seo.rating_value')->label('Average rating')->numeric()->minValue(1)->maxValue(5)->step(0.1)->placeholder('4.9')
                ->required(fn ($get) => (int) $get('seo.review_count') > 0)->validationMessages(['required' => 'Enter the average rating (1 to 5) that goes with the review count.'])
                ->helperText('Out of 5. Needed with the review count: search engines show stars only with both.'),
            TextInput::make('sort')->numeric()->default(0)->helperText('Order inside menus and lists.'),
        ]);
    }
}
