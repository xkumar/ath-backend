<?php

namespace App\Support\PageTemplates;

use App\Http\Controllers\Api\TripController;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Setting;
use App\Models\Trip;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * "Find trips" (designed in docs/mockups/find-trips.html): every published trip with filters (destination, activity, region, trip type,
 * length, price, difficulty, travel month), a name search and a sort. The filter lists and their counts are made on the page from the
 * trips, so a new trip, activity or region shows up without any setup. The page only holds the heading, the intro and the quick shortcuts.
 */
class FindTripsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Find your trip',
        'lead' => 'Treks, tours and climbs in Nepal, Bhutan and Tibet. Narrow the list by where, how long, how hard and when.',
    ];

    public const LENGTHS = ['1-7' => 'Up to 7 days', '8-14' => '8 to 14 days', '15-21' => '15 to 21 days', '22+' => '22 days and more'];

    public static function label(): string
    {
        return 'Find trips (all trips with filters)';
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function fields(): array
    {
        return [
            Placeholder::make('find_note')->label('')->columnSpanFull()
                ->content('Every published trip is listed here. The filters (destination, activity, region, difficulty, months) are built from the trips themselves, so edit those on each trip.'),
            Section::make('Top of the page')->columnSpanFull()->schema([
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading']),
                Textarea::make('sections.lead')->label('Intro text')->rows(2)->placeholder(self::DEFAULTS['lead']),
            ]),
            Section::make('Quick shortcuts')->columnSpanFull()->description('Small buttons under the intro that tick a few filters in one click. Leave a filter empty to ignore it.')->schema([
                Repeater::make('sections.shortcuts')->hiddenLabel()->reorderable()->collapsible()->itemLabel(fn (array $state) => $state['label'] ?? null)->addActionLabel('Add shortcut')->columns(5)->schema([
                    TextInput::make('label')->required()->maxLength(40)->columnSpan(1),
                    Select::make('destination')->options(fn () => Destination::orderBy('name')->pluck('name', 'name'))->placeholder('Any'),
                    Select::make('activity')->options(fn () => Activity::orderBy('name')->pluck('name', 'name'))->placeholder('Any'),
                    Select::make('days')->label('Trip length')->options(self::LENGTHS)->placeholder('Any'),
                    Select::make('type')->label('Trip type')->options(['group' => 'Group departures', 'private' => 'Private trips'])->placeholder('Any'),
                ]),
            ]),
        ];
    }

    public static function data(Page $page): array
    {
        $cards = app(TripController::class);
        $trips = Trip::published()
            ->with(['destination', 'activity', 'moreActivities', 'regions', 'cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])
            ->orderBy('sort')->orderBy('id')->get();

        // the filter uses the trip's level (1 easiest to 5 hardest); a trip that only has a name gets the level of that name in Settings > difficulty names
        $names = collect(Setting::where('key', 'difficulty_names')->first()?->value ?? [])->values();

        $shortcuts = collect(($page->sections ?? [])['shortcuts'] ?? [])->filter(fn ($s) => filled($s['label'] ?? null))
            ->map(fn ($s) => array_filter(['label' => $s['label'], 'destination' => $s['destination'] ?? null, 'activity' => $s['activity'] ?? null, 'days' => $s['days'] ?? null, 'type' => $s['type'] ?? null]))->values()->all();

        return [
            'shortcuts' => $shortcuts,
            'trips' => $trips->map(fn (Trip $t) => $cards->card($t) + [
                'destination' => $t->destination?->name,
                'activity' => $t->activity?->name,
                'activities' => collect([$t->activity?->name])->merge($t->moreActivities->pluck('name'))->filter()->unique()->values()->all(),   // the main activity first, then the others
                'regions' => $t->regions->pluck('name')->values()->all(),
                'difficulty' => self::difficulty($t, $names),
                'months' => collect($t->best_months ?? [])->map(fn ($m) => (int) $m)->filter(fn ($m) => $m >= 1 && $m <= 12)->values()->all(),
            ])->values()->all(),
        ];
    }

    /** @return array{name: ?string, level: ?int, note: ?string}|null */
    private static function difficulty(Trip $t, $names): ?array
    {
        $level = $t->difficulty_level ?: (($i = $names->search($t->difficulty_name)) !== false && $t->difficulty_name ? $i + 1 : null);
        $level = $level && $level <= 5 ? (int) $level : null;
        $name = $t->difficulty_name ?: ($level ? $names->get($level - 1) : null);
        if (! $level && ! $name) {
            return null;
        }

        return ['name' => $name, 'level' => $level, 'note' => trim(strip_tags((string) $t->difficulty_note)) ?: null];
    }
}
