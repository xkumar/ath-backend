<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/** Public JSON for the Next.js site. Only published trips are visible. */
class TripController extends Controller
{
    public function index(): JsonResponse
    {
        $trips = Trip::published()->with(['destination', 'cardImage', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->orderBy('sort')->get();

        return response()->json(['data' => $trips->map(fn (Trip $t) => [
            'slug' => $t->slug,
            'title' => $t->title,
            'days' => $t->duration_days,
            'destination' => $t->destination->name,
            'image' => $t->cardImage?->url,
            'from_price' => $this->fromPrice($t),
            'group_pricing' => (bool) $t->group_pricing,
        ])]);
    }

    /** The choices of "How did you find Ace the Himalaya?": the same list as the inquiry form (edit it in Forms), so the booking form always matches. */
    private function sources(): array
    {
        $f = \App\Models\Form::where('slug', 'trip-inquiry')->first();
        $field = collect($f?->fields ?? [])->firstWhere('name', 'how_found');
        $list = collect($field['options'] ?? [])->map(fn ($o) => is_array($o) ? ($o['label'] ?? $o['value'] ?? '') : (string) $o)->filter(fn ($x) => trim((string) $x) !== '')->values()->all();

        return $list ?: ['Tripadvisor', 'Google Search', 'Friend Recommendation', "I'm a Previous Client", 'Others'];
    }

    /** The offer picked for a trip, as the small label on its card. */
    private function offerBadge(Trip $t): ?array
    {
        $o = $t->liveOffer();

        $price = $this->fromPrice($t);

        $code = $price !== null ? $t->offerCode($price) : null;

        return $o ? ['title' => $o->title, 'discount' => $code?->label(), 'code' => $code?->code] : null;   // the label of the code that sets the offer price
    }

    /** What a trip card (home page rails, related trips) needs. */
    public function card(Trip $t): array
    {
        return [
            'slug' => $t->slug,
            'title' => $t->title,
            'days' => $t->duration_days,
            'image' => $t->cardImage?->url ?? $t->galleryMedia->first()?->url,   // the card photo, else the first gallery photo
            'from_price' => $this->offered($t, $this->fromPrice($t)),
            'old_price' => $this->offered($t, $this->fromPrice($t)) !== $this->fromPrice($t) ? $this->fromPrice($t) : null,
            'award' => (bool) $t->is_travelers_choice,
            'offer' => $this->offerBadge($t),
            'type' => $t->group_departures ? 'both' : 'private',   // every trip can be private
        ];
    }

    public function show(string $slug): JsonResponse
    {
        $trip = Trip::published()->where('slug', $slug)->with([
            'destination', 'activity', 'regions', 'cardImage',
            'priceTiers' => fn ($q) => $q->whereNull('departure_id')->orderBy('min_pax'),
            'itineraryDays', 'packingItems', 'faqs', 'notices', 'galleryMedia', 'mapImage', 'videoReviews.thumbnailMedia',
        ])->firstOrFail();

        $setting = fn (string $k, $default = null) => Setting::where('key', $k)->value('value') ?? $default;
        $alt = $trip->max_altitude_m;

        $data = [
            'slug' => $trip->slug,
            'title' => $trip->title,
            'display_title' => $trip->title.' - '.$trip->duration_days.($trip->duration_days === 1 ? ' Day' : ' Days'),
            'lead' => $trip->summary,
            'travelers_choice' => $trip->is_travelers_choice,
            'destination' => ['name' => $trip->destination->name, 'slug' => $trip->destination->slug],
            'activity' => $trip->activity ? ['name' => $trip->activity->name, 'slug' => $trip->activity->slug] : null,
            'regions' => $trip->regions->pluck('name'),
            'facts' => [
                'country' => $trip->destination->name,
                'duration_days' => $trip->duration_days,
                'difficulty' => $trip->difficulty_level ? ['name' => $trip->difficulty_name, 'level' => $trip->difficulty_level, 'note' => $trip->difficulty_note] : null,
                'activity' => $trip->activity_label ?: $trip->activity?->name,
                'max_altitude_m' => $alt,
                'max_altitude_ft' => $alt ? (int) round($alt * 3.28084) : null,
                'best_season' => \App\Support\BestSeason::format($trip->best_months),
                'accommodation' => $trip->accommodation,
                'accommodation_tip' => $trip->accommodation_tip,
                'meals' => $trip->meals,
                'meals_tip' => $trip->meals_tip,
                'start_place' => $trip->start_place,
                'end_place' => $trip->end_place,
            ],
            'highlights' => ['title' => $trip->highlights_title, 'html' => $trip->highlights],
            'overview_title' => $trip->overview_title,
            'related_title' => $trip->related_title,
            'overview' => $trip->overview,
            'gallery' => $trip->galleryMedia->map(fn ($m) => $this->image($m))->values(),
            'card_image' => $trip->cardImage?->url,   // the picture of the trip card (the booking form uses it when the trip has no gallery)
            'rating' => [
                'show' => (bool) $trip->show_tripadvisor,
                'count' => $setting('tripadvisor_review_count'),
                'url' => $setting('tripadvisor_url'),
                'google_count' => $setting('google_review_count'),
                'google_url' => $setting('google_url'),
            ],
            'price' => [
                'currency' => 'USD',
                'from' => $this->offered($trip, $this->fromPrice($trip)),
                'old_from' => $this->offered($trip, $this->fromPrice($trip)) !== $this->fromPrice($trip) ? $this->fromPrice($trip) : null,   // struck through next to the offer price
                'group_pricing' => (bool) $trip->group_pricing,
                // the booking form starts from these full prices: the offer's discount is only taken off when the traveller types the code
                'tiers' => $trip->group_pricing ? $trip->priceTiers->map(fn ($p) => ['min_pax' => $p->min_pax, 'max_pax' => $p->max_pax, 'label' => $p->label, 'price' => intdiv($p->price_cents, 100)])->values() : [],
                'offer_tiers' => $trip->group_pricing ? $trip->priceTiers->map(fn ($p) => ['min_pax' => $p->min_pax, 'max_pax' => $p->max_pax, 'label' => $p->label, 'price' => $this->offered($trip, intdiv($p->price_cents, 100))])->values() : [],
            ],
            'booking' => [
                'provider' => $trip->booking_provider, 'wetravel_ref' => $trip->wetravel_ref, 'deposit_percent' => $trip->depositPercent(),
                'fee_percent' => \App\Payments\Pricing::feePercent(),
                'min_participants' => $trip->minParticipants(),
                'private_min_participants' => max(1, (int) $trip->private_min_pax),
                'promo' => \App\Models\PromoCode::availableFor($trip),   // the booking form asks for a code only when there is one to use
                'addons' => $this->addons($trip),
                'sources' => $this->sources(),
            ],
            'group' => ['enabled' => (bool) $trip->group_departures, 'note' => $this->richOrNull($trip->group_departure_note)],
            'private_note' => $this->richOrNull($trip->private_note),
            'departures_title' => $trip->departures_title ?: null,
            'faqs_title' => $trip->faqs_title ?: null,
            'price_note' => $trip->price_note ?: null,
            'contact' => $this->contact(),
            'offer' => ($o = $trip->liveOffer()) ? $this->offerBadge($trip) + ['description' => $o->description ?: null, 'ends_at' => $o->ends_at->toIso8601String()] : null,
            'trust_signals' => $this->trustSignals($trip),
            'help_video' => $trip->group_departures ? $this->helpVideo($trip) : null,
            'why_book' => $this->whyBook($trip),
            'departures' => $trip->group_departures ? $this->departures($trip) : [],
            'private_departures' => $trip->private_show_dates ? $this->departures($trip, 'private') : [],
            'private_price' => $trip->private_show_dates ? $this->privatePrice($trip) : null,   // null: the normal price applies
            'itinerary' => $trip->itineraryDays->map(fn ($d) => [
                'day' => $d->day_no, 'title' => $d->title, 'summary' => $d->summary, 'body' => $d->body,
                'stats' => [
                    'altitudes' => collect($d->altitudes ?? [])->filter(fn ($a) => ! empty($a['altitude_m']))->map(fn ($a) => ['place' => $a['place'] ?? '', 'm' => (int) ($a['altitude_m'] ?? 0), 'ft' => (int) round(($a['altitude_m'] ?? 0) * 3.28084)])->values(),
                    'activities' => collect($d->activities ?? [])->filter(fn ($a) => filled($a['duration'] ?? null))->map(fn ($a) => ['type' => $a['type'] ?? '', 'value' => $a['duration']] + \App\Support\ActivityTypes::present($a['type'] ?? null))->values(),
                    'distance' => $d->distance_km !== null ? rtrim(rtrim(number_format((float) $d->distance_km, 1), '0'), '.').' km / '.rtrim(rtrim(number_format($d->distance_km * 0.621371, 2), '0'), '.').' mi' : null,
                    'driving_distance' => $d->driving_distance_km !== null ? rtrim(rtrim(number_format((float) $d->driving_distance_km, 1), '0'), '.').' km / '.rtrim(rtrim(number_format($d->driving_distance_km * 0.621371, 2), '0'), '.').' mi' : null,
                    'overnight' => $d->accommodation, 'meals' => \App\Support\Meals::format($d->meal_options) ?? 'No meals included',
                ],
                'videos' => collect($d->videos ?? [])->filter(fn ($v) => filled($v['code'] ?? null))->map(fn ($v) => ['code' => $v['code'], 'title' => $v['title'] ?? null])->values(),
                'photos' => $d->photoMedia()->map(fn ($m) => $this->image($m))->values(),
            ])->values(),
            'itinerary_notes' => \App\Support\ItineraryNotes::forTrip($trip->itinerary_notes, $trip->custom_notes),
            'inclusions' => [
                'title' => $trip->inclusions_title,
                'groups' => collect($trip->inclusion_groups ?? [])->map(fn ($g) => ['name' => $g['name'] ?? '', 'icon' => $g['icon'] ?? 'accommodation', 'html' => $g['items'] ?? ''])->values(),
                'excludes' => ['title' => $trip->exclusions_title, 'html' => $trip->exclusions],
            ],
            'packing' => ['intro' => $this->richOrNull($trip->packing_intro), 'note' => $this->richOrNull($trip->packing_note), 'groups' => $this->packingGroups($trip)],
            'map' => ['image' => $trip->mapImage?->url, 'file' => $trip->mapImage ? rtrim(config('app.url'), '/').'/api/trips/'.$trip->slug.'/map-download' : null, 'elevation' => $trip->elevation_profile ?? [], 'distance' => $trip->show_distance ? $this->distanceTable($trip) : null],
            'video' => $trip->video_url ? ['url' => $trip->video_url, 'title' => $trip->video_title] : null,
            'faqs' => $this->grouped($trip->faqs, 'group_name', null, ['question', 'answer']),
            'good_to_know' => ['title' => filled($trip->good_to_know_title) ? $trip->good_to_know_title : 'Good to know', 'intro' => $trip->good_to_know_intro, 'items' => $trip->notices->map(fn ($n) => ['title' => $n->title, 'body' => $n->body])->values()],
            'reviews' => $this->reviews($trip),
            'video_reviews' => $trip->videoReviews->map(fn ($v) => [
                'title' => $v->title, 'code' => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', (string) $v->youtube_url, $m) ? $m[1] : null, 'thumbnail' => $v->thumbnailMedia?->url,
            ])->filter(fn ($v) => $v['code'])->values(),
            'different' => $this->different(),
            'related' => $this->related($trip),
            'show_pdf' => (bool) $trip->show_pdf,
            'seo' => $trip->seo,
        ];

        // a marker like {{note:helicopter-option}} in any text becomes that note (Site settings > Notes)
        $data = json_decode(json_encode($data), true);   // lists inside the data are collections: make everything plain arrays so every text is reached
        array_walk_recursive($data, function (&$v) {
            // a notice pasted into a day as plain text ("Helicopter Option", "Pokhara Road Update") that is also a site note becomes that note, so it looks the same on every day
            if (is_string($v) && str_contains($v, '<blockquote')) {
                $v = \App\Support\TripImport\NoteMarkers::apply($v)[0];
            }
            if (is_string($v) && str_contains($v, '{{')) {
                $v = \App\Support\ItineraryNotes::expand($v);
            }
        });

        return response()->json(['data' => $data]);
    }

    /** The first Ace Expert of Site settings: the number shown in "Questions about this trip?". */
    private function contact(): ?array
    {
        $e = collect(Setting::where('key', 'ace_experts')->value('value') ?: [])->first();
        if (! $e || empty($e['phone'])) {
            return null;
        }
        $countries = json_decode(file_get_contents(database_path('data/countries.json')), true);
        $dial = collect($countries)->firstWhere(0, $e['phone_country'] ?? 'NP')[2] ?? '';
        $number = trim($dial.' '.$e['phone']);
        $digits = preg_replace('/\D+/', '', $number);

        return ['name' => $e['name'] ?? '', 'phone' => $number, 'tel' => '+'.$digits, 'whatsapp_url' => ! empty($e['whatsapp']) ? 'https://wa.me/'.$digits : null];
    }

    /** The trust points chosen for this trip, in the chosen order. */
    private function trustSignals(Trip $trip): array
    {
        $all = collect(Setting::where('key', 'booking_trust_signals')->value('value') ?: [])->keyBy('id');
        $deposit = rtrim(rtrim(number_format($trip->depositPercent(), 2), '0'), '.');

        return collect($trip->trust_signals ?: [])->map(fn ($id) => $all[$id]['text'] ?? null)->filter()
            ->map(fn ($t) => str_replace('{deposit}', $deposit, $t))->values()->all();
    }

    /** The booking help video for this trip's provider (Site settings), or null when none is set. */
    private function helpVideo(Trip $trip): ?array
    {
        $get = fn (string $k) => Setting::where('key', $k)->value('value');
        $url = trim((string) $get($trip->booking_provider === 'hbl' ? 'help_video_hbl' : 'help_video_wetravel'));
        if ($url === '') {
            return null;
        }
        preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/shorts/)([\w-]{11})~', $url, $m);

        return [
            'title' => $get('help_video_title') ?: 'Need help booking your trip?',
            'description' => $get('help_video_description') ?: 'Watch our step-by-step video guide.',
            'url' => $url,
            'code' => $m[1] ?? null,
        ];
    }

    /** The editor saves an empty box as "<p></p>": treat text with nothing visible in it as empty. */
    private function richOrNull(?string $html): ?string
    {
        // a rich text editor leaves "<p></p>", "<p><br></p>" or "<p>&nbsp;</p>" behind when it is cleared: that is empty
        return $html && preg_replace('/[\s\x{00A0}\x{200B}]+/u', '', html_entity_decode(strip_tags($html, '<img><iframe>'), ENT_QUOTES | ENT_HTML5)) !== '' ? $html : null;
    }

    private function related(Trip $trip): array
    {
        // trips picked in the editor (Related trips tab), in that order; none picked: the automatic list below
        $picked = $trip->relatedTrips()->published()->with(['cardImage', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->orderBy('related_trips.sort')->limit(12)->get();
        if ($picked->isNotEmpty()) {
            return $picked->map(fn (Trip $t) => $this->card($t))->all();
        }

        return Trip::published()->where('id', '!=', $trip->id)->with(['cardImage', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])
            ->orderByRaw('destination_id = ? desc', [$trip->destination_id])->orderBy('sort')->limit(8)->get()
            ->map(fn (Trip $t) => $this->card($t))->all();   // the same card as everywhere else
    }

    /** @return array{url:string,alt:?string,title:?string,caption:?string,width:?int,height:?int} */
    private function image(\Awcodes\Curator\Models\Media $m): array
    {
        return ['url' => $m->url, 'alt' => $m->alt, 'title' => $m->title, 'caption' => $m->caption, 'width' => $m->width, 'height' => $m->height];
    }

    /** The distance table of the trip page: the rows saved in the editor, else generated from the itinerary, with the total distance. */
    private function distanceTable(Trip $trip): ?array
    {
        $fmt = fn ($n, int $d = 1) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.');
        $source = collect($trip->distance_table ?: \App\Support\DistanceTable::fromItinerary($trip));
        $rows = $source->map(fn ($r) => [
            'day' => (string) ($r['day'] ?? ''), 'start' => $r['start'] ?? '', 'end' => $r['end'] ?? '',
            'distance' => isset($r['distance_km']) && $r['distance_km'] !== '' && $r['distance_km'] !== null ? ['km' => $fmt($r['distance_km']), 'mi' => $fmt($r['distance_km'] * 0.621371)] : null,
            'duration' => ($r['duration'] ?? null) ?: null,
            'altitude' => ! empty($r['altitude_m']) ? ['m' => (int) $r['altitude_m'], 'ft' => (int) round($r['altitude_m'] * 3.28084)] : null,
        ])->values();
        if ($rows->isEmpty()) {
            return null;
        }
        $km = $source->sum(fn ($r) => (float) ($r['distance_km'] ?? 0));

        return ['rows' => $rows->all(), 'total' => $km > 0 ? ['km' => $fmt($km), 'mi' => $fmt($km * 0.621371)] : null];
    }

    /** A per-person price (whole dollars) after the trip's live offer. */
    private function offered(Trip $t, ?int $dollars): ?int
    {
        return $dollars !== null ? $t->offerPrice($dollars) : $dollars;
    }

    /** Headline price: the tier that covers 2 travellers (the usual booking), else the cheapest. */
    private function fromPrice(Trip $t): ?int
    {
        if (! $t->group_pricing) {
            return $t->singlePriceCents() ? intdiv($t->singlePriceCents(), 100) : null;   // one Trip Price, no group sizes
        }
        $tiers = $t->priceTiers->whereNull('departure_id');
        $shown = $tiers->firstWhere('is_display', true);   // the tier marked "display price" in the admin
        $two = $tiers->first(fn ($p) => $p->min_pax <= 2 && ($p->max_pax === null || $p->max_pax >= 2));
        $cents = $shown?->price_cents ?? $two?->price_cents ?? $tiers->min('price_cents');

        return $cents ? intdiv($cents, 100) : null;
    }

    /** Price per person for 1 traveller (the tier that covers 1 person; else the smallest group size), in whole dollars. */
    private function onePersonPrice(Trip $t): ?int
    {
        if (! $t->group_pricing) {
            return $this->fromPrice($t);
        }
        $tiers = $t->priceTiers->whereNull('departure_id')->sortBy('min_pax');
        $one = $tiers->first(fn ($p) => $p->min_pax <= 1 && ($p->max_pax === null || $p->max_pax >= 1)) ?? $tiers->first();

        return $one ? intdiv($one->price_cents, 100) : $this->fromPrice($t);
    }

    /** Traveller reviews: this trip's own Tripadvisor, Google, Trustpilot and Exped reviews first, then every other review. Newest first in both groups. */
    private function reviews(Trip $trip): array
    {
        $newestFirst = fn ($q) => $q->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id');
        $own = $newestFirst($trip->reviews()->whereIn('reviews.source', ['tripadvisor', 'google', 'trustpilot', 'exped']))->get();
        $rest = $newestFirst(\App\Models\Review::query()->whereNotIn('reviews.id', $own->pluck('id')))->limit(40)->get();

        return $own->concat($rest)->take(40)->map(fn ($r) => [
            'name' => $r->name, 'country' => $r->country, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body, 'source' => $r->source,
            'date' => $r->reviewed_at?->toDateString(), 'this_trip' => $own->contains('id', $r->id),
        ])->values()->all();
    }

    /** The "What makes this trip different?" blocks from Site settings. */
    private function different(): array
    {
        $get = fn (string $k) => Setting::where('key', $k)->value('value');
        $items = collect($get('different_items') ?: [])->map(function ($i) {
            $m = \Awcodes\Curator\Models\Media::find(is_array($i['icon'] ?? null) ? ($i['icon'][0] ?? null) : ($i['icon'] ?? null));

            return ['icon' => $m ? ['url' => $m->url, 'alt' => $i['title'] ?? ''] : null, 'title' => $i['title'] ?? '', 'html' => $i['text'] ?? ''];
        })->filter(fn ($i) => $i['title'] !== '' || $i['html'] !== '')->values()->all();

        return ['title' => $get('different_title') ?: 'What makes this trip different?', 'items' => $items];
    }

    /** Extras a traveler can add in our own checkout: the add-ons written on the trip, then the shared ones ticked on it. Prices in whole dollars, as on the rest of the page. */
    private function addons(Trip $trip): array
    {
        return $trip->offeredAddons()   // the trip's own add-ons first, then the shared ones
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'description' => $a->description, 'price' => $a->price_cents / 100, 'unit' => $a->pricing_unit, 'max_qty' => $a->max_qty ?: null])->all();
    }

    /** The private trip's own prices in whole dollars, with the one to show ("from"): the display price, else the one for 2, else the cheapest. */
    private function privatePrice(Trip $trip): ?array
    {
        if (! $p = $trip->privatePricing()) {
            return null;
        }
        $tiers = collect($p['tiers']);
        $shown = $tiers->firstWhere('is_display', true) ?? $tiers->first(fn ($t) => $t['min_pax'] <= 2 && ($t['max_pax'] === null || $t['max_pax'] >= 2));

        return ['group' => $p['group'], 'from' => intdiv($shown['price_cents'] ?? $tiers->min('price_cents'), 100),
            'tiers' => $tiers->map(fn ($t) => ['min_pax' => $t['min_pax'], 'max_pax' => $t['max_pax'], 'label' => $t['label'], 'price' => intdiv($t['price_cents'], 100)])->all()];
    }

    /** @return list<array<string,mixed>> */
    private function departures(Trip $trip, string $kind = 'group'): array
    {
        $was = $this->onePersonPrice($trip);   // the departure cards always show the price for 1 person
        $price = $this->offered($trip, $was);

        return $trip->departures()->where('kind', $kind)->bookable($trip->bookingDeadlineDays($kind))->orderBy('start_date')->limit(2000)->get()->map(function ($d) use ($trip, $price, $was) {
            $start = $d->start_date->toDateString();
            $end = $d->end_date->toDateString();
            return ['id' => $d->id, 'start' => $start, 'end' => $end, 'status' => $d->status, 'status_text' => $d->status_text ?: ($d->status === 'limited' && $d->hasSeatLimit() && $d->seatsLeft() > 0 ? 'Only '.$d->seatsLeft().' '.($d->seatsLeft() === 1 ? 'space' : 'spaces').' left' : null), 'seats_left' => $d->seatsLeft(),
                'price' => $d->price_override_cents ? intdiv($d->price_override_cents, 100) : $price,
                // the price it would have been is sent too, so the card strikes it through (custom departure price, or the trip's offer)
                'old_price' => $d->price_override_cents ? (intdiv($d->price_override_cents, 100) !== $was ? $was : null) : ($price !== $was ? $was : null),
                'custom' => (bool) $d->price_override_cents];   // the booking link is built by the page from the dates: it was over half of each departure's data
        })->all();
    }

    /** Group a collection by one column, keeping order. */
    /** The packing categories with their items; a category's note is included only when its switch is on and it has text. */
    private function packingGroups(Trip $trip): array
    {
        $chosen = \App\Support\PackingIcons::chosen();

        return collect($this->grouped($trip->packingItems, 'category', null, ['text', 'quantity', 'description']))->map(function ($g) use ($trip, $chosen) {
            $n = $trip->packing_notes[$g['name']] ?? [];
            $g['note'] = ! empty($n['on']) && filled(strip_tags((string) ($n['html'] ?? ''))) ? $n['html'] : null;
            $g['icon'] = $icon = \App\Support\PackingIcons::for($g['name'], $chosen);
            $g['icon_picture'] = ($def = \App\Support\IconRegistry::all()[$icon] ?? null) ? \App\Support\IconRegistry::isPicture($def) : false;   // a picture is loaded as a file

            return $g;
        })->all();
    }

    private function grouped($items, string $by, ?string $valueKey, array $fields = []): array
    {
        $out = [];
        foreach ($items as $i) {
            $key = $i->{$by} ?: 'General';
            $out[$key] ??= ['name' => $key, 'items' => []];
            $out[$key]['items'][] = $valueKey ? $i->{$valueKey} : collect($fields)->mapWithKeys(fn ($f) => [$f => $i->{$f}])->all();
        }

        return array_values($out);
    }

    /** The trip map as a file download (the same picture that is shown on the page). */
    /** "Why book ... with Nepal's leading trekking agency?": the title, the points and the closing text written in the trip's "Why book" tab; nothing when the tab is empty. */
    private function whyBook(Trip $trip): ?array
    {
        $filled = fn ($h) => trim(strip_tags((string) $h)) !== '';
        $points = collect($trip->why_points ?? [])->pluck('text')->filter($filled)->values()->all();
        if (! $points) {
            return null;
        }

        return [
            'title' => ($trip->why_title ?: null) ?? 'Why book the '.$trip->title.' with Nepal’s leading trekking agency?',
            'points' => $points,
            'note' => $filled($trip->why_note) ? $trip->why_note : null,
        ];
    }

    /** The trip as a PDF: the "Download PDF" button of the trip page. */
    public function pdf(string $slug)
    {
        $trip = Trip::published()->where('slug', $slug)->where('show_pdf', true)->firstOrFail();   // switched off in the Extras tab: no button and no file
        $data = $this->show($slug)->getData(true)['data'];
        $pdf = \App\Support\TripPdf::cached($data, $trip->id);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            // the same file for everyone: browsers and a CDN in front of the site may keep it as long as our own copy
            'Cache-Control' => 'public, max-age='.\App\Support\TripPdf::TTL_SECONDS,
            'Content-Disposition' => 'attachment; filename="'.self::fileName($trip->title).'-'.$trip->duration_days.($trip->duration_days === 1 ? '-Day' : '-Days').'.pdf"',
        ]);
    }

    /** The map, elevation graph and distance table as a PDF, for the team (not linked from the website): /api/trips/{slug}/distance */
    public function distancePdf(string $slug)
    {
        $trip = Trip::published()->where('slug', $slug)->firstOrFail();
        $data = $this->show($slug)->getData(true)['data'];
        abort_unless(\App\Support\TripPdf::hasMapParts($data), 404, 'This trip has no map, elevation or distance yet.');

        return response(\App\Support\TripPdf::renderDistance($data), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store',
            'Content-Disposition' => 'inline; filename="'.self::fileName($trip->title).'-Distance.pdf"',
        ]);
    }

    public function packingPdf(string $slug)
    {
        $trip = Trip::published()->where('slug', $slug)->firstOrFail();
        $data = $this->show($slug)->getData(true)['data'];
        abort_unless(\App\Support\TripPdf::hasPacking($data), 404, 'This trip has no packing list yet.');

        return response(\App\Support\TripPdf::renderPacking($data), 200, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store',
            'Content-Disposition' => 'inline; filename="'.self::fileName($trip->title).'-Packing-List.pdf"',
        ]);
    }

    public function downloadMap(string $slug)
    {
        $trip = Trip::published()->where('slug', $slug)->with('mapImage')->firstOrFail();
        $map = $trip->mapImage;
        abort_unless($map && Storage::disk($map->disk)->exists($map->path), 404);

        return Storage::disk($map->disk)->download($map->path, self::fileName($trip->title).'-Map.'.($map->ext ?: pathinfo($map->path, PATHINFO_EXTENSION)));
    }

    /** The trip name as a download's file name, each word capitalized: "Everest Base Camp Trek" becomes "Everest-Base-Camp-Trek". */
    private static function fileName(string $title): string
    {
        $words = preg_split('/[^A-Za-z0-9]+/', \Illuminate\Support\Str::ascii(str_replace(["'", '’'], '', $title)), -1, PREG_SPLIT_NO_EMPTY);

        return implode('-', array_map('ucfirst', $words)) ?: 'Trip';
    }
}
