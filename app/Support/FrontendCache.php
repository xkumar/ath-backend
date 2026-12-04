<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the website (Next.js) to drop its stored copy of what was just saved in the admin, so the change shows up on the next page load,
 * and to refresh everything else in the background (the website keeps its pages for days).
 * Calls made while saving are collected and sent once, after the request is finished.
 */
class FrontendCache
{
    /** @var array<string, true> */
    private static array $pending = [];

    /** @var array<int, true> reviews and video reviews saved in this request: their trips are looked up when the call is sent, after the trips are linked */
    private static array $reviews = [];

    /** @var array<int, true> */
    private static array $videos = [];

    private static bool $scheduled = false;

    public static function trip(?string $slug): void
    {
        if ($slug) {
            self::queue("trip-{$slug}");
        }
    }

    /** A page made in Pages (and the list of pages). */
    public static function page(?string $slug): void
    {
        if ($slug) {
            self::queue("page-{$slug}");
        }
        self::queue('pages');
    }

    /** A destination landing page (and the list of destinations). */
    public static function destination(?string $slug): void
    {
        if ($slug) {
            self::queue("destination-{$slug}");
        }
        self::queue('destinations');
    }

    /** An activity landing page (and the list of activities). */
    public static function activity(?string $slug): void
    {
        if ($slug) {
            self::queue("activity-{$slug}");
        }
        self::queue('activities');
    }

    /** A region landing page (and the list of regions). */
    public static function region(?string $slug): void
    {
        if ($slug) {
            self::queue("region-{$slug}");
        }
        self::queue('regions');
    }

    /** A blog category page (/category/x/), the blog list and the list of categories. */
    public static function category(?string $slug): void
    {
        if ($slug) {
            self::queue("category-{$slug}");
        }
        self::queue('categories');
        self::queue('page-blog');
    }

    /** The home page (its sections). */
    public static function home(): void
    {
        self::queue('home');
    }

    /** The header and footer menus (Website > Menus). */
    public static function menus(): void
    {
        self::queue('menus');
    }

    /** Every trip (site settings, menus... that appear on all of them). */
    public static function allTrips(): void
    {
        self::queue('trips');
    }

    /** A blog post: its own page, the blog list and the category pages. */
    public static function post(): void
    {
        self::queue('posts');
        self::queue('categories');
        self::queue('page-blog');
    }

    public static function author(): void
    {
        self::queue('posts');
    }

    /** A team member: the profiles and the pages that list the team. */
    public static function team(): void
    {
        self::queue('team');
        self::queue('pages');
    }

    /** A review or video review: the home page, the pages (reviews, about...), the guides' profiles and the trips it is shown on. */
    public static function review(\App\Models\Review|\App\Models\VideoReview $review): void
    {
        if (config('services.frontend.revalidate_secret')) {
            $review instanceof \App\Models\Review ? self::$reviews[$review->id] = true : self::$videos[$review->id] = true;
        }
        self::queue('home');
        self::queue('pages');
        self::queue('team');
    }

    /** A seasonal offer changes the top bar and the prices on trips. */
    public static function offer(): void
    {
        foreach (['site', 'home', 'pages', 'trips'] as $tag) {
            self::queue($tag);
        }
    }

    /** The contacts, footer and other texts of Site settings. */
    public static function site(): void
    {
        self::queue('site');
    }

    public static function forms(): void
    {
        self::queue('forms');
    }

    public static function icons(): void
    {
        self::queue('icons');
    }

    /** Something shown on the website that has no page of its own (a picture's text, an add-on...): every page is refreshed in the background. */
    public static function content(): void
    {
        self::queue(null);
    }

    /** Everything the website keeps (after something that changes pictures or addresses everywhere, such as media:tidy). */
    public static function everything(): void
    {
        foreach (['home', 'menus', 'trips', 'pages', 'destinations', 'activities', 'regions', 'categories', 'site', 'team', 'posts', 'forms', 'icons', 'sitemap'] as $tag) {
            self::queue($tag);
        }
    }

    private static function queue(?string $tag): void
    {
        if (! config('services.frontend.revalidate_secret')) {
            return;   // not set up (tests, local without the website): nothing to refresh
        }
        if ($tag !== null) {
            self::$pending[$tag] = true;
        }
        if (! self::$scheduled) {
            self::$scheduled = true;
            app()->terminating(fn () => self::flush());
        }
    }

    public static function flush(): void
    {
        if (! self::$scheduled) {
            return;
        }
        $tags = [...array_keys(self::$pending), ...self::reviewedTrips()];
        self::$pending = self::$reviews = self::$videos = [];
        self::$scheduled = false;
        $tags[] = 'sitemap';   // anything saved may add, remove or rename an address: the sitemaps are rebuilt too
        try {
            Http::withHeaders(['x-revalidate-secret' => (string) config('services.frontend.revalidate_secret')])
                ->timeout(3)->post(rtrim((string) config('services.frontend.url'), '/').'/api/revalidate/', ['tags' => array_values(array_unique($tags)), 'stale' => ['content']]);
        } catch (\Throwable $e) {
            Log::warning('Could not refresh the website cache: '.$e->getMessage());   // the cache simply expires on its own
        }
    }

    /** @return list<string> */
    private static function reviewedTrips(): array
    {
        if (! self::$reviews && ! self::$videos) {
            return [];
        }

        return \App\Models\Trip::query()
            ->whereHas('reviews', fn ($q) => $q->withTrashed()->whereIn('reviews.id', array_keys(self::$reviews)))
            ->orWhereHas('videoReviews', fn ($q) => $q->whereIn('video_reviews.id', array_keys(self::$videos)))
            ->pluck('slug')->map(fn ($slug) => "trip-{$slug}")->all();
    }
}
