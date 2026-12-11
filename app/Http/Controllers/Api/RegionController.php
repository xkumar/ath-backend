<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Region;
use App\Support\InlineText;
use Illuminate\Http\JsonResponse;

/** A region's landing page (/everest-region-treks/): the general activity page for the trips of the region. Same answer as /api/activities/{slug}. */
class RegionController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Region::pluck('slug')]);
    }

    public function show(string $slug): JsonResponse
    {
        $r = Region::where('slug', $slug)->with(['heroMedia', 'destination', 'activity'])->firstOrFail();
        $cards = app(TripController::class);
        $trips = $r->trips()->published()->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->orderBy('region_trip.sort')->orderBy('trips.id')->get();
        $hero = $r->heroMedia;
        $name = $r->name.' Treks';   // Everest Region Treks

        return response()->json(['data' => [
            'name' => $name,
            'slug' => $r->slug,
            'parent' => $r->activity ? ['name' => $r->activity->name, 'slug' => $r->activity->slug] : null,
            'destination' => $r->destination ? ['name' => $r->destination->name, 'slug' => $r->destination->slug] : null,
            'lead' => $r->intro ?: null,
            'body' => $r->body ?: null,
            'hero' => $hero ? ['url' => $hero->url, 'alt' => $hero->alt ?: $r->name, 'width' => $hero->width, 'height' => $hero->height] : null,
            'regions' => ['heading' => '', 'intro' => null, 'items' => []],   // a region page has no regions of its own
            'trips' => ['heading' => $r->trips_heading ?: "All $name", 'count' => $trips->count(), 'items' => $trips->map(fn ($t) => $cards->card($t))->values()->all()],
            'content' => ['heading' => $r->content_heading ?: "$name: what to know", 'items' => collect($r->content ?? [])->filter(fn ($i) => filled($i['title'] ?? null) && filled($i['text'] ?? null))->map(fn ($i) => ['title' => InlineText::plain($i['title']), 'title_html' => InlineText::html($i['title']), 'text' => InlineText::paragraphs($i['text'])])->values()->all()],
            'faqs' => collect($r->faqs ?? [])->filter(fn ($f) => filled($f['question'] ?? null) && filled($f['answer'] ?? null))->map(fn ($f) => ['question' => InlineText::plain($f['question']), 'question_html' => InlineText::html($f['question']), 'answer' => InlineText::paragraphs($f['answer'])])->values()->all(),
            'seo' => $r->seo ?? (object) [],
        ]]);
    }
}
