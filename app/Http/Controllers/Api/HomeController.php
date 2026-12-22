<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\HomepageSection;
use App\Models\Post;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Trip;
use App\Models\VideoReview;
use Awcodes\Curator\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/** The home page, section by section, as set in the admin (Website > Homepage Sections). Only the hero for now. */
class HomeController extends Controller
{
    /** A text field of a section as plain text: an editor document (what a rich text editor keeps) is turned into its words, so the page never gets an object. */
    private static function plain(mixed $v): ?string
    {
        if (is_array($v)) {
            $parts = [];
            array_walk_recursive($v, function ($val, $key) use (&$parts) {
                if ($key === 'text' && is_string($val)) {
                    $parts[] = $val;
                }
            });
            $v = trim(preg_replace('/\s+/', ' ', implode(' ', $parts)));
        }

        return is_string($v) && $v !== '' ? $v : null;
    }

    /** Site settings > Homepage: search engines. Empty fields are null: the website then keeps its standard title and description. */
    private function seo(): array
    {
        $get = fn (string $k) => Setting::where('key', $k)->value('value');
        $img = $get('home_seo_image');
        $m = Media::find(is_array($img) ? ($img[0] ?? null) : $img);

        return [
            'title' => ($t = trim((string) $get('home_seo_title'))) !== '' ? $t : null,
            'description' => ($d = trim((string) $get('home_seo_description'))) !== '' ? $d : null,
            'image' => $m ? ['url' => $m->url, 'alt' => $m->alt ?: 'Ace the Himalaya', 'width' => $m->width, 'height' => $m->height] : null,
            'noindex' => (bool) $get('home_seo_noindex'),
        ];
    }

    public function show(): JsonResponse
    {
        $section = fn (string $type) => HomepageSection::where('type', $type)->where('is_active', true)->value('data') ?: null;
        $hero = $section('hero');
        $tabs = $section('trip_tabs');
        $reviews = $section('testimonials');
        $videos = $section('video_reviews');
        $why = $section('why_ace');
        $about = $section('founder');
        $destinations = $section('destinations');
        $activities = $section('activities');
        $comparison = $section('comparison');
        $faq = $section('faq');
        $expert = $section('expert');
        $rails = $section('country_rails');
        $blog = $section('blog');
        $community = $section('community');

        return response()->json(['data' => [
            'seo' => $this->seo(),
            // the sections that are switched on, in the order set in the admin
            'order' => HomepageSection::where('is_active', true)->orderBy('sort')->orderBy('id')->pluck('type')->all(),
            'hero' => $hero ? $this->hero($hero) : null,
            'trip_tabs' => $tabs ? $this->tripTabs($tabs) : null,
            'testimonials' => $reviews ? $this->testimonials($reviews) : null,
            'video_reviews' => $videos ? $this->videoReviews($videos) : null,
            'why_ace' => $why ? $this->whyAce($why) : null,
            'about' => $about ? $this->about($about, $section('credentials')) : null,
            'destinations' => $destinations ? $this->destinations($destinations) : null,
            'activities' => $activities ? $this->activities($activities) : null,
            'comparison' => $comparison ? $this->comparison($comparison) : null,
            'faq' => $faq ? $this->faq($faq) : null,
            'expert' => $expert ? $this->expert($expert) : null,
            'country_rails' => $rails ? $this->countryRails($rails) : null,
            'community' => $community ? $this->community($community) : null,
            'blog' => $blog ? $this->blog($blog) : null,
        ]]);
    }

    /** "Community support": an introduction with two buttons, a grid of photos and the lines of major works, each with an icon. */
    private function community(array $d): ?array
    {
        $items = collect($d['items'] ?? [])->map(fn ($i) => [
            'icon' => \App\Support\IconRegistry::all()[$i['icon'] ?? ''] ?? null ? $i['icon'] : 'community-students',
            'html' => trim(preg_replace('#</?p\b[^>]*>#i', '', (string) ($i['text'] ?? ''))),   // the editor wraps a line in a paragraph: the page puts it beside the icon
        ])->filter(fn ($i) => strip_tags($i['html']) !== '')->values()->all();
        $photos = collect($d['photos'] ?? [])->map(function ($p) {
            $id = is_array($p['image'] ?? null) ? ($p['image'][0] ?? null) : ($p['image'] ?? null);
            $m = $id ? Media::find($id) : null;

            return $m ? ['url' => $m->url, 'alt' => $m->alt ?: ($m->title ?: ''), 'width' => $m->width, 'height' => $m->height] : null;
        })->filter()->take(4)->values()->all();
        $button = fn (string $k) => filled($d[$k.'_label'] ?? null) && filled($d[$k.'_url'] ?? null) ? ['label' => $d[$k.'_label'], 'url' => $d[$k.'_url']] : null;

        return $items ? [
            'eyebrow' => $d['eyebrow'] ?? 'Community support',
            'heading' => $d['heading'] ?? 'Giving back through Sambhav Nepal',
            'intro' => ($d['intro_html'] ?? null) ?: null,
            'button' => $button('button'),
            'button2' => $button('button2'),
            'photos' => $photos,
            'items' => $items,
        ] : null;
    }

    /** "Blog from the Himalayas": the newest published posts, the first one large. */
    private function blog(array $d): ?array
    {
        $posts = Post::with(['category', 'featuredMedia'])->where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(max(1, (int) ($d['count'] ?? 4)))->get()
            ->map(fn ($p) => ['title' => $p->title, 'url' => '/'.$p->slug.'/', 'category' => $p->category?->name, 'image' => $p->featuredMedia?->url])->values()->all();

        return $posts ? ['heading' => $d['heading'] ?? 'Blog from the Himalayas', 'link_label' => $d['link_label'] ?? 'View all blogs', 'posts' => $posts] : null;
    }

    /** "Best of Bhutan", "Best of Tibet"...: a rail of trip cards each, in the order chosen in the admin. */
    private function countryRails(array $d): array
    {
        $ids = collect($d['rails'] ?? [])->pluck('trip_ids')->flatten()->unique()->all();
        $trips = Trip::published()->whereIn('id', $ids)->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->get()->keyBy('id');
        $cards = app(TripController::class);

        return collect($d['rails'] ?? [])->filter(fn ($r) => filled($r['heading'] ?? null))->map(fn ($r) => [
            'heading' => $r['heading'],
            'text' => ($r['text'] ?? null) ?: null,
            'trips' => collect($r['trip_ids'] ?? [])->map(fn ($id) => $trips[$id] ?? null)->filter()->map(fn ($t) => $cards->card($t))->values()->all(),
        ])->filter(fn ($r) => $r['trips'])->values()->all();
    }

    /** "Speak to an Expert": a text with a button, and the Ace Experts of Site settings to flip through. */
    private function expert(array $d): ?array
    {
        $experts = collect(app(SiteController::class)->show()->getData(true)['data']['experts'] ?? [])->filter(fn ($e) => ! empty($e['phone']))->values()->all();

        return $experts ? [
            'heading' => $d['heading'] ?? 'Speak to an Expert',
            'text' => $d['text'] ?? null,
            'button_label' => $d['button_label'] ?? 'Schedule a Call',
            'button_url' => \App\Models\Setting::where('key', 'calendly_link')->value('value') ?: ($d['calendly_url'] ?? null),   // Site settings > Schedule a call (an older link typed in the section still works)
            'experts' => $experts,
        ] : null;
    }

    /** The home page FAQ: questions and rich-text answers written in the section itself. */
    private function faq(array $d): ?array
    {
        $items = collect($d['items'] ?? [])->filter(fn ($i) => filled($i['question'] ?? null) && filled($i['answer'] ?? null))
            ->map(fn ($i) => ['question' => $i['question'], 'answer' => $i['answer']])->values()->all();

        return $items ? ['eyebrow' => $d['eyebrow'] ?? null, 'heading' => $d['heading'] ?? 'Frequently Asked Questions', 'intro' => ($d['intro_html'] ?? null) ?: self::plain($d['intro'] ?? null), 'items' => $items] : null;
    }

    /** A comparison block (e.g. "Everest Base Camp Popular Options"): one card per trip option, rows that line up across the cards. */
    private function comparison(array $d): ?array
    {
        $trips = Trip::published()->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->whereIn('id', collect($d['options'] ?? [])->pluck('trip_id')->filter())->get()->keyBy('id');
        $cards = app(TripController::class);
        $options = collect($d['options'] ?? [])->map(function ($o) use ($trips, $cards) {
            $trip = $trips[$o['trip_id'] ?? null] ?? null;
            if (! $trip) {
                return null;
            }
            $card = $cards->card($trip);

            return [
                'label' => $o['label'] ?? '',
                'badge' => ($o['badge'] ?? null) ?: null,
                'best_for' => ($o['best_for'] ?? null) ?: null,
                'trip' => ['title' => $trip->title, 'url' => '/trip/'.$trip->slug.'/', 'days' => $card['days'], 'from_price' => $card['from_price'], 'image' => $card['image']],
                // what the option includes (a tick) and what it does not (greyed out), in the order written
                'items' => collect($o['items'] ?? [])->filter(fn ($i) => filled($i['text'] ?? null))->map(fn ($i) => ['text' => $i['text'], 'included' => (bool) ($i['included'] ?? false)])->values()->all(),
            ];
        })->filter()->values()->all();

        if (! $options) {
            return null;
        }

        return ['eyebrow' => $d['eyebrow'] ?? null, 'heading' => $d['heading'] ?? '', 'intro' => self::plain($d['intro'] ?? null), 'options' => $options];
    }

    /** "Explore by Activity": the tiles chosen in the admin, with filter buttons for the destinations they belong to. */
    private function activities(array $d): array
    {
        $rows = collect($d['tiles'] ?? []);
        $acts = Activity::with(['destination', 'heroMedia'])->whereIn('id', $rows->pluck('activity_id')->filter())->get()->keyBy('id');
        $tiles = $rows->map(function ($t) use ($acts) {
            $a = $acts[$t['activity_id'] ?? null] ?? null;
            if (! $a || ! $a->is_active) {
                return null;
            }
            $m = ($id = is_array($t['image'] ?? null) ? ($t['image'][0] ?? null) : ($t['image'] ?? null)) ? Media::find($id) : $a->heroMedia;

            return [
                'label' => ($t['label'] ?? null) ?: preg_replace('/\s+in\s+'.preg_quote($a->destination->name, '/').'$/i', '', $a->name),
                'destination' => $a->destination->name,
                'url' => '/'.$a->slug.'/',
                'image' => $m ? ['url' => $m->url, 'alt' => $a->name] : null,
                'trips' => Trip::published()->inActivity($a->id)->count(),
            ];
        })->filter()->values();

        return [
            'heading' => $d['heading'] ?? 'Explore by Activity',
            'intro' => self::plain($d['intro'] ?? null),
            'filters' => $tiles->pluck('destination')->unique()->values()->all(),
            'tiles' => $tiles->all(),
        ];
    }

    /**
     * "Journey to the Himalayan Lands": one photo tile per destination, with its trip count and main activities. The tiles chosen in the admin
     * (destination and picture) come in that order; with none chosen, every destination that has a hero image is shown.
     */
    private function destinations(array $d): array
    {
        $rows = collect($d['tiles'] ?? [])->filter(fn ($t) => ! empty($t['destination_id']));
        $load = ['heroMedia', 'activities' => fn ($q) => $q->where('is_active', true)->orderBy('sort')->orderBy('id')];
        if ($rows->isEmpty()) {
            $rows = Destination::where('is_active', true)->whereNotNull('hero_media_id')->orderBy('sort')->orderBy('id')->pluck('id')->map(fn ($id) => ['destination_id' => $id]);
        }
        $dests = Destination::with($load)->whereIn('id', $rows->pluck('destination_id'))->get()->keyBy('id');

        $tiles = $rows->map(function ($t) use ($dests) {
            $dest = $dests[$t['destination_id']] ?? null;
            if (! $dest || ! $dest->is_active) {
                return null;
            }
            $m = ($id = is_array($t['image'] ?? null) ? ($t['image'][0] ?? null) : ($t['image'] ?? null)) ? Media::find($id) : $dest->heroMedia;
            if (! $m) {
                return null;   // a tile needs a picture
            }

            return [
                'name' => $dest->name,
                'url' => '/'.$dest->slug.'/',
                'image' => ['url' => $m->url, 'alt' => $dest->name],
                'trips' => Trip::published()->where('destination_id', $dest->id)->count(),
                // "Trekking in Nepal" -> "Trekking"
                'activities' => $dest->activities->take(3)->map(fn ($a) => preg_replace('/\s+in\s+'.preg_quote($dest->name, '/').'$/i', '', $a->name))->values()->all(),
            ];
        })->filter()->values()->all();

        return ['heading' => $d['heading'] ?? 'Journey to the Himalayan Lands', 'intro' => self::plain($d['intro'] ?? null), 'tiles' => $tiles];
    }

    /** "Your Trusted Partner...": a video and two photos beside the about text, with the awards and certificates row below. */
    private function about(array $d, ?array $credentials): array
    {
        $img = function ($id, ?string $alt = null) {
            $m = ($id = is_array($id) ? ($id[0] ?? null) : $id) ? Media::find($id) : null;

            return $m ? ['url' => $m->url, 'alt' => $alt ?: ($m->alt ?? ''), 'width' => $m->width, 'height' => $m->height] : null;
        };
        $badges = collect($credentials['items'] ?? [])->filter(fn ($i) => filled($i['title'] ?? null))
            ->map(fn ($i) => ['name' => $i['title'], 'description' => $i['description'] ?? $i['text'] ?? null, 'image' => $img($i['image'] ?? null, $i['title']), 'link' => ($i['link'] ?? null) ?: null])->values()->all();

        return [
            'heading' => $d['heading'] ?? 'Your Trusted Partner for Himalayan Treks & Tours',
            'body' => $d['body'] ?? null,
            'video' => ! empty($d['youtube_url']) ? ['url' => $d['youtube_url'], 'label' => $d['video_label'] ?? 'Watch our story', 'code' => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', $d['youtube_url'], $m) ? $m[1] : null] : null,
            'photos' => array_values(array_filter([$img($d['photo_group'] ?? null), $img($d['photo_team'] ?? null)])),
            'link_label' => $d['link_label'] ?? null,
            'link_url' => $d['link_url'] ?? null,
            'badges' => $badges,
        ];
    }

    /** "Why choose Ace the Himalaya": an introduction and a grid of points with an illustration each. */
    private function whyAce(array $d): array
    {
        return [
            'eyebrow' => $d['eyebrow'] ?? 'Why Ace?',
            'heading' => $d['heading'] ?? 'Why choose Ace the Himalaya',
            'intro' => self::plain($d['intro'] ?? null),
            'link_label' => $d['link_label'] ?? null,
            'link_url' => $d['link_url'] ?? null,
            'points' => collect($d['points'] ?? [])->filter(fn ($p) => filled($p['title'] ?? null))
                ->map(fn ($p) => ['title' => $p['title'], 'icon' => $p['icon'] ?? 'check', 'text' => $p['text'] ?? ''])->values()->all(),
        ];
    }

    /** Text reviews by source ("Loved by travellers worldwide"): the ones ticked "Show on the home page", newest first; with none ticked, the newest of each source. */
    private function testimonials(array $d): array
    {
        $max = max(1, (int) ($d['max_per_carousel'] ?? 12));
        $setting = fn (string $k) => Setting::where('key', $k)->value('value');
        $newest = fn ($q) => $q->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id');
        $featured = Review::where('is_featured', true)->exists();

        $sources = collect(['tripadvisor', 'google', 'trustpilot', 'exped'])->reject(fn ($src) => in_array($src, Review::hiddenSources(), true))->map(function ($src) use ($max, $setting, $newest, $featured) {
            $q = Review::where('source', $src);
            if ($featured) {
                $q->where('is_featured', true);
            }
            $rows = $newest($q)->limit($max)->get();

            return [
                'source' => $src,
                'count' => $setting($src.'_review_count') ? (int) $setting($src.'_review_count') : null,
                'url' => $setting($src.'_url') ?: null,
                'reviews' => $rows->map(fn ($r) => ['name' => $r->name, 'country' => $r->country, 'rating' => (int) $r->rating, 'title' => $r->title, 'body' => $r->body, 'date' => $r->reviewed_at?->toDateString()])->values()->all(),
            ];
        })->filter(fn ($s) => $s['reviews'])->values()->all();

        return ['heading' => $d['heading'] ?? 'Loved by travellers worldwide', 'subheading' => $d['subheading'] ?? null, 'sources' => $sources];
    }

    /** "They Aced It!": the newest video reviews, with the first trip each one is about. */
    private function videoReviews(array $d): array
    {
        $items = VideoReview::with(['thumbnailMedia', 'trips:id,title'])->orderByDesc('created_at')->orderBy('sort')->orderByDesc('id')->limit(max(1, (int) ($d['count'] ?? 20)))->get()
            ->map(fn ($v) => [
                'title' => $v->title,
                'trip' => $v->trips->first()?->title,
                'code' => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', (string) $v->youtube_url, $m) ? $m[1] : null,
                'thumbnail' => $v->thumbnailMedia?->url,
            ])->filter(fn ($v) => $v['code'])->values()->all();

        return ['heading' => $d['heading'] ?? 'They Aced It!', 'subheading' => $d['subheading'] ?? null, 'items' => $items];
    }

    /** The trip tabs ("Find your next adventure"): each tab lists its trips in the order chosen in the admin. */
    private function tripTabs(array $d): array
    {
        $ids = collect($d['tabs'] ?? [])->pluck('trip_ids')->flatten()->unique()->all();
        $trips = Trip::published()->whereIn('id', $ids)->with(['cardImage', 'galleryMedia', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->get()->keyBy('id');
        $cards = app(TripController::class);

        return [
            'heading' => $d['heading'] ?? 'Find your next adventure',
            'subheading' => $d['subheading'] ?? null,
            'tabs' => collect($d['tabs'] ?? [])->filter(fn ($t) => filled($t['label'] ?? null))->map(fn ($t) => [
                'label' => $t['label'],
                'icon' => $t['icon'] ?? 'best',
                'trips' => collect($t['trip_ids'] ?? [])->map(fn ($id) => $trips[$id] ?? null)->filter()->map(fn ($trip) => $cards->card($trip))->values()->all(),
            ])->filter(fn ($t) => $t['trips'])->values()->all(),
        ];
    }

    private function hero(array $d): array
    {
        $file = fn ($v) => ($path = is_array($v) ? ($v[0] ?? null) : $v) ? Storage::url($path) : null;
        $poster = ($id = is_array($d['poster'] ?? null) ? ($d['poster'][0] ?? null) : ($d['poster'] ?? null)) ? Media::find($id) : null;
        // a video chosen from the media library is used instead of an uploaded one
        $library = function (string $key) use ($d) {
            $id = is_array($d[$key] ?? null) ? ($d[$key][0] ?? null) : ($d[$key] ?? null);

            return $id ? Media::find($id)?->url : null;
        };

        return [
            'title' => $d['title'] ?? 'Premier Trekking Company in Nepal',
            'subtitle' => $d['subtitle'] ?? null,
            'search_placeholder' => $d['search_placeholder'] ?? 'Search trips',
            'video' => $library('video_media') ?: $file($d['video'] ?? null),
            'video_mobile' => $library('video_mobile_media') ?: $file($d['video_mobile'] ?? null),
            'poster' => $poster?->url,
            'trust' => collect($d['trust'] ?? [])->filter(fn ($t) => filled($t['value'] ?? null))
                ->map(fn ($t) => ['value' => $t['value'], 'label' => $t['label'] ?? '', 'icon' => $this->trustIcon($t['icon'] ?? null)])->values()->all(),
        ];
    }

    /** The icon of a trust bar item: a name from the Icons section ("hero-summit"). The short names saved before the icon picker ("summit") still work; no icon at all stays empty. */
    private function trustIcon(?string $icon): ?string
    {
        $icon = trim((string) $icon);

        return $icon === '' ? null : (str_contains($icon, '-') ? $icon : 'hero-'.$icon);
    }
}
