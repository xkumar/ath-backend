<?php

namespace App\Support\TripImport;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Import from the current site": reads a trip page of the old site and saves it as a DRAFT trip with a review report.
 * A trip with the same address is not refused: its content is replaced (the trip, its departures and bookings stay). Pictures that are in the library are reused.
 */
final class UrlImport
{
    /** @param list<int> $regionIds */
    public function run(string $url, ?int $destinationId = null, ?int $activityId = null, array $regionIds = []): Trip
    {
        @set_time_limit(300);
        $url = TripExtractor::normalizeUrl($url);

        // a trip with this address (draft, published or in the trash) has its content replaced, so its departures, bookings and prices stay
        $slug = basename(rtrim($url, '/'));
        $old = Trip::withTrashed()->where('slug', $slug)->first();

        try {
            $res = Http::timeout(60)->withUserAgent('Mozilla/5.0 (Ace the Himalaya trip import)')->get($url);
        } catch (\Throwable) {
            throw new RuntimeException('The current site could not be reached. Try again in a moment.');
        }
        if ($res->status() === 404) {
            throw new RuntimeException('That page was not found on the current site. Check the address.');
        }
        if (! $res->successful()) {
            throw new RuntimeException('The current site answered with an error ('.$res->status().'). Try again in a moment.');
        }

        $d = (new TripExtractor(
            function (array $urls): array {
                // all the review pages at once (one slow page does not hold up the others)
                $out = [];
                try {
                    $responses = Http::pool(fn ($pool) => array_map(fn ($u) => $pool->as($u)->timeout(15)->withUserAgent('Mozilla/5.0 (Ace the Himalaya trip import)')->get($u), $urls));
                    foreach ($responses as $u => $r) {
                        if ($r instanceof \Illuminate\Http\Client\Response && $r->successful()) {
                            $out[$u] = $r->body();
                        }
                    }
                } catch (\Throwable) {
                    // the short texts stay
                }

                return $out;
            },
            fn (string $name, string $title) => Review::where('source', 'tripadvisor')->where('name', $name)->where('title', $title)->exists(),
        ))->extract($res->body(), $url);

        // where the trip goes: what was chosen, else what the old page says
        [$guessDest, $guessAct] = TripImporter::place($d);
        $destination = $destinationId ? Destination::find($destinationId) : $guessDest;
        if (! $destination) {
            throw new RuntimeException('The destination could not be found from the page. Choose one in the form and import again.');
        }
        $activity = $activityId ? Activity::find($activityId) : ($guessAct && $guessAct->destination_id === $destination->id ? $guessAct : null);

        $images = new ImageFetcher;
        [$reviewsBefore, $videosBefore] = [Review::count(), VideoReview::count()];

        $trip = DB::transaction(function () use ($old, $images, $d, $destination, $activity, $regionIds, $url) {
            // an existing trip keeps its state (a trashed one comes back as a draft) and the date it was published
            if ($old?->trashed()) {
                $old->restore();
                $old->forceFill(['status' => 'draft', 'published_at' => null])->saveQuietly();
            }
            $options = ['status' => $old?->status ?? 'draft', 'regions' => $regionIds, 'replace' => (bool) $old];

            $trip = (new TripImporter(fn ($ref, $alt) => $images->media($ref, $alt)))->import($d, $destination, $activity, $options, ['imported_from' => $url]);
            if ($old?->published_at) {
                $trip->forceFill(['published_at' => $old->published_at])->saveQuietly();
            }

            return $trip;
        });
        $trip->forceFill(['import_report' => $this->report($d, $trip, $images, Review::count() - $reviewsBefore, VideoReview::count() - $videosBefore, (bool) $destinationId, (bool) $activityId, (bool) $old)])->saveQuietly();

        return $trip->fresh();
    }

    private function report(array $d, Trip $trip, ImageFetcher $images, int $newReviews, int $newVideos, bool $pickedDestination, bool $pickedActivity, bool $replaced = false): array
    {
        $count = fn (string $k) => count($d[$k] ?? []);
        $found = [
            'Itinerary days' => $count('itinerary'),
            'Itinerary photos' => array_sum(array_map(fn ($x) => count($x['photos'] ?? []), $d['itinerary'] ?? [])),
            'Inclusion groups' => $trip->inclusion_groups ? count($trip->inclusion_groups) : 0,
            'Exclusions' => $trip->exclusions ? substr_count($trip->exclusions, '<li>') : 0,
            'Packing items' => $count('packing'),
            'FAQs' => $count('faqs'),
            'Good to know notices' => $trip->notices()->count(),
            'Gallery pictures' => $count('gallery'),
            'Price tiers' => $count('price_tiers'),
            'Highlights' => $count('highlights'),
            'Elevation stops' => $count('elevation'),
            'Reviews on the page' => $count('reviews'),
            'Video reviews' => $count('video_reviews'),
            'Related trips found here' => $trip->relatedTrips()->count(),
        ];

        $empty = [];
        foreach ([
            'overview' => 'Overview', 'highlights' => 'Highlights', 'itinerary' => 'Itinerary', 'inclusions' => 'Inclusions and exclusions', 'packing' => 'Packing list',
            'faqs' => 'FAQs', 'notices' => 'Good to know', 'gallery' => 'Gallery', 'elevation' => 'Elevation profile', 'reviews' => 'Reviews',
        ] as $key => $label) {
            $v = $d[$key === 'overview' ? 'overview_html' : $key] ?? null;
            if (blank($v)) {
                $empty[] = $label;
            }
        }
        foreach ([[$trip->map_image_id, 'Route map picture'], [$trip->card_image_id, 'Trip card picture'], [$trip->video_url, 'Trek video'], [$trip->summary, 'Summary'],
            [$trip->max_altitude_m, 'Max altitude'], [$trip->best_months, 'Best season'], [$trip->accommodation, 'Accommodation'], [$trip->meals, 'Meals'], [$trip->start_place, 'Start / end point']] as [$v, $label]) {
            if (blank($v)) {
                $empty[] = $label;
            }
        }
        if (! $trip->price_cents && ! $trip->priceTiers()->exists()) {
            $empty[] = 'Price';
        }

        $check = [];
        if ($replaced) {
            $check[] = 'This trip was already here: its content (text, itinerary, packing list, FAQs, gallery, prices) was replaced with the current site\'s. Departures, bookings and the state (Draft or Published) were kept.';
        }
        $check[] = 'Destination: '.$trip->destination?->name.($pickedDestination ? ' (chosen in the form)' : ' (found from the page)');
        $check[] = $trip->activity ? 'Activity: '.$trip->activity->name.($pickedActivity ? ' (chosen in the form)' : ' (found from the page: check it)') : 'Activity: none found on the page, choose one';
        if (! ($d['facts']['Duration']['value'] ?? null)) {
            $check[] = 'The page has no duration: it is set to '.$trip->duration_days.' day(s) from the itinerary';
        }
        if (! $trip->booking_provider) {
            $check[] = 'No booking provider: the page has no WeTravel booking button. Choose how the trip is booked before publishing.';
        }
        if ($trip->price_cents === null && ! $trip->priceTiers()->exists()) {
            $check[] = 'No price was found: Group pricing is on with no prices. Add them under Prices.';
        }
        if ($newReviews || $newVideos) {
            $check[] = "Added to the review libraries (they show on the Reviews pages): {$newReviews} review(s), {$newVideos} video review(s)";
        }

        // the site notes (Site settings > Notes) placed in the days in place of the old page's notices
        $placed = [];
        foreach ($trip->itineraryDays as $day) {
            if (preg_match_all('/\{\{note:([\w-]+)\}\}/', (string) $day->body, $m)) {
                foreach ($m[1] as $id) {
                    $placed[$id] = ($placed[$id] ?? 0) + 1;
                }
            }
        }
        if ($placed) {
            $titles = \App\Support\ItineraryNotes::options();
            $check[] = 'Site notes placed in the itinerary (the text comes from Site settings > Notes): '.collect($placed)->map(fn ($n, $id) => ($titles[$id] ?? $id).($n > 1 ? " × {$n}" : ''))->implode(', ');
        }

        $links = $d['links'] ?? ['internal' => [], 'external' => []];

        return [
            'source' => $d['source_url'],
            'at' => now()->toIso8601String(),
            'found' => $found,
            'empty' => $empty,
            'to_fill' => ['Departures and dates', 'Day-by-day meals, altitude and distances', 'Why book this trip', 'Add-ons', 'Itinerary notes'],
            'images' => ['new' => $images->downloaded, 'reused' => $images->reused, 'failed' => array_values(array_unique($images->failed))],
            'internal_links' => $links['internal'],
            'external_links' => count($links['external']),
            'check' => $check,
        ];
    }
}
