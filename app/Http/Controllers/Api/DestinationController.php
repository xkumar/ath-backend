<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use App\Models\Post;
use App\Models\Review;
use App\Models\Trip;
use Illuminate\Http\JsonResponse;

/** A destination's landing page (/bhutan/): the text, the featured trips, the trips of each activity, reviews, guide, FAQs and blog posts. */
class DestinationController extends Controller
{
    /** The most cards shown under one activity heading. */
    private const PER_ACTIVITY = 6;

    public function index(): JsonResponse
    {
        return response()->json(['data' => Destination::where('is_active', true)->pluck('slug')]);
    }

    public function show(string $slug): JsonResponse
    {
        $d = Destination::where('is_active', true)->where('slug', $slug)->with('heroMedia')->firstOrFail();
        $cards = app(TripController::class);
        $load = ['cardImage', 'galleryMedia', 'moreActivities:activities.id', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')];
        $trips = Trip::published()->where('destination_id', $d->id)->with($load)->orderBy('sort')->orderBy('id')->get();
        $card = fn ($t) => $cards->card($t);

        // featured: the trips picked in the admin, else the first six
        $picked = collect($d->featured_trip_ids ?? [])->map(fn ($id) => $trips->firstWhere('id', (int) $id))->filter();
        $featured = ($picked->isNotEmpty() ? $picked : $trips->take(6))->map($card)->values()->all();

        $activities = $d->activities()->where('is_active', true)->get()->map(function ($a) use ($trips, $card) {
            $mine = $trips->filter(fn ($t) => in_array($a->id, $t->activityIds(), true));   // the trips with it as main activity and the ones that also show in it

            return $mine->isEmpty() ? null : ['name' => $a->name, 'slug' => $a->slug, 'url' => '/'.$a->slug.'/', 'intro' => $a->intro ?: null, 'count' => $mine->count(), 'trips' => $mine->take(self::PER_ACTIVITY)->map($card)->values()->all()];   // at most six cards; "View all" shows the real number
        })->filter()->values()->all();

        $hero = $d->heroMedia;

        return response()->json(['data' => [
            'name' => $d->name,
            'slug' => $d->slug,
            'lead' => $d->intro ?: null,
            'body' => filled(trim(strip_tags((string) $d->body))) ? $d->body : null,   // rich text written in the admin
            'hero' => $hero ? ['url' => $hero->url, 'alt' => $hero->alt ?: $d->name, 'width' => $hero->width, 'height' => $hero->height] : null,
            'featured' => $featured,
            'activities' => $activities,
            'reviews' => $this->reviews($trips),
            'guide' => ['intro' => filled(trim(strip_tags((string) $d->guide_intro))) ? $d->guide_intro : null, 'items' => collect($d->guide ?? [])->filter(fn ($i) => \App\Support\InlineText::plain($i['title'] ?? null) !== '' && filled(trim(strip_tags((string) ($i['text'] ?? '')))))->map(fn ($i) => ['icon' => $i['icon'] ?? null, 'title' => \App\Support\InlineText::plain($i['title']), 'title_html' => \App\Support\InlineText::html($i['title']), 'text' => $i['text']])->values()->all()],
            'faqs' => collect($d->faqs ?? [])->filter(fn ($f) => \App\Support\InlineText::plain($f['question'] ?? null) !== '' && filled(trim(strip_tags((string) ($f['answer'] ?? '')))))->map(fn ($f) => ['question' => \App\Support\InlineText::plain($f['question']), 'question_html' => \App\Support\InlineText::html($f['question']), 'answer' => $f['answer']])->values()->all(),
            'blog' => $this->blog($trips),
            'seo' => $d->seo ?? (object) [],
        ]]);
    }

    /** Reviews of this destination's trips first, then the newest of the others. */
    private function reviews($trips): array
    {
        $newest = fn ($q) => $q->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id');
        $own = $trips->isEmpty() ? collect() : $newest(Review::query()->whereHas('trips', fn ($q) => $q->whereIn('trips.id', $trips->pluck('id'))))->limit(12)->get();
        $rest = $newest(Review::query()->whereNotIn('reviews.id', $own->pluck('id')))->limit(12)->get();

        return $own->concat($rest)->take(12)->map(fn ($r) => ['name' => $r->name, 'country' => $r->country, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body, 'source' => $r->source, 'date' => $r->reviewed_at?->toDateString()])->values()->all();
    }

    /** Posts linked to this destination's trips first, then the newest posts. Four in all. */
    private function blog($trips): array
    {
        $live = fn ($q) => $q->with(['category', 'featuredMedia'])->where('status', 'published')->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()))->orderByDesc('published_at')->orderByDesc('id');
        $own = $trips->isEmpty() ? collect() : $live(Post::query())->whereHas('trips', fn ($q) => $q->whereIn('trips.id', $trips->pluck('id')))->limit(4)->get();
        $rest = $own->count() < 4 ? $live(Post::query())->whereNotIn('id', $own->pluck('id'))->limit(4 - $own->count())->get() : collect();

        return $own->concat($rest)->map(fn ($p) => ['title' => $p->title, 'url' => '/'.$p->slug.'/', 'category' => $p->category?->name, 'image' => $p->featuredMedia?->url])->values()->all();
    }
}
