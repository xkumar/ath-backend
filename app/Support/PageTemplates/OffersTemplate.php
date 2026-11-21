<?php

namespace App\Support\PageTemplates;

use App\Http\Controllers\Api\TripController;
use App\Models\Page;
use App\Models\SeasonOffer;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/** "Offers": every offer running now with the trips it was picked on (Trip editor > Offers tab). */
class OffersTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Offers',
        'intro' => 'Save on selected treks and tours while these offers run.',
        'empty_text' => 'There are no offers running right now. Check back soon, or browse all our trips.',
    ];

    public static function label(): string
    {
        return 'Offers';
    }

    public static function fields(): array
    {
        return [
            TextInput::make('sections.heading')->label('Heading (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
            Textarea::make('sections.intro')->label('Intro text')->rows(2)->placeholder(self::DEFAULTS['intro'])->columnSpanFull(),
            Textarea::make('sections.empty_text')->label('Text when no offer is running')->rows(2)->placeholder(self::DEFAULTS['empty_text'])->columnSpanFull(),
            Placeholder::make('offers_note')->label('')->content('Offers are created under Offers & Pricing > Season offers. A trip shows here when the offer is picked in its Offers tab, while the offer is switched on and between its dates.')->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $cards = app(TripController::class);
        $offers = SeasonOffer::active()->orderBy('ends_at')->get()->map(function ($o) use ($cards) {
            $trips = \App\Models\Trip::published()->where('season_offer_id', $o->id)->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->orderBy('sort')->get();

            return [
                'title' => $o->title, 'description' => $o->description ?: null, 'discount' => $o->discountLabel(), 'ends_at' => $o->ends_at->toIso8601String(),
                'trips' => $trips->map(fn ($t) => $cards->card($t))->values()->all(),
            ];
        })->filter(fn ($o) => $o['trips'])->values();

        return ['offers' => $offers];
    }
}
