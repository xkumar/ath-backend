<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Region;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

/** An activity's landing page (/trekking-in-nepal/): text, its regions (when it has any), all its trips, a text with headings and FAQs. */
class ActivityController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Activity::where('is_active', true)->pluck('slug')]);
    }

    public function show(string $slug): JsonResponse
    {
        $a = Activity::where('is_active', true)->where('slug', $slug)->with(['heroMedia', 'destination'])->firstOrFail();
        $cards = app(TripController::class);
        $trips = Trip::published()->where('activity_id', $a->id)->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id'), 'regions'])->orderBy('sort')->orderBy('id')->get();

        // the regions picked in the admin, in that order, each with the number of this activity's trips in it; an empty region is not listed
        $regions = collect($a->region_ids ?? [])->map(fn ($id) => Region::with('heroMedia')->find($id))->filter()->map(function (Region $r) use ($trips) {
            $n = $trips->filter(fn ($t) => $t->regions->contains('id', $r->id))->count();

            return $n ? ['name' => $r->name, 'slug' => $r->slug, 'url' => '/'.$r->slug.'/', 'intro' => $r->intro ?: null, 'image' => $r->heroMedia?->url, 'count' => $n] : null;
        })->filter()->values()->all();

        $hero = $a->heroMedia;
        $name = $a->name;

        return response()->json(['data' => [
            'name' => $name,
            'slug' => $a->slug,
            'parent' => null,
            'destination' => $a->destination ? ['name' => $a->destination->name, 'slug' => $a->destination->slug] : null,
            'lead' => $a->intro ?: null,
            'body' => $a->body ?: null,   // rich text written in the admin
            'hero' => $hero ? ['url' => $hero->url, 'alt' => $hero->alt ?: $name, 'width' => $hero->width, 'height' => $hero->height] : null,
            'regions' => ['heading' => $a->regions_heading ?: "$name: regions", 'intro' => $a->regions_intro ?: null, 'items' => $regions],
            'trips' => ['heading' => $a->trips_heading ?: "All $name trips", 'count' => $trips->count(), 'items' => $trips->map(fn ($t) => $cards->card($t))->values()->all()],
            'content' => ['heading' => $a->content_heading ?: "$name: what to know", 'items' => collect($a->content ?? [])->filter(fn ($i) => \App\Support\InlineText::plain($i['title'] ?? null) !== '' && filled(trim(strip_tags((string) ($i['text'] ?? '')))))->map(fn ($i) => ['title' => \App\Support\InlineText::plain($i['title']), 'title_html' => \App\Support\InlineText::html($i['title']), 'text' => $i['text']])->values()->all()],
            'faqs' => collect($a->faqs ?? [])->filter(fn ($f) => \App\Support\InlineText::plain($f['question'] ?? null) !== '' && filled(trim(strip_tags((string) ($f['answer'] ?? '')))))->map(fn ($f) => ['question' => \App\Support\InlineText::plain($f['question']), 'question_html' => \App\Support\InlineText::html($f['question']), 'answer' => $f['answer']])->values()->all(),
            'seo' => $a->seo ?? (object) [],
        ]]);
    }
}
