<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the website (Next.js) to drop its cached copy of a trip as soon as something about it is saved,
 * so a change in the admin (provider, departures, prices...) shows up on the next page load.
 * Calls made while saving are collected and sent once, after the request is finished.
 */
class FrontendCache
{
    /** @var array<string, true> */
    private static array $pending = [];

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

    /** Everything the website keeps (after something that changes pictures or addresses everywhere, such as media:tidy). */
    public static function everything(): void
    {
        foreach (['home', 'menus', 'trips', 'pages', 'destinations', 'activities', 'regions', 'categories', 'site', 'team', 'posts', 'sitemap'] as $tag) {
            self::queue($tag);
        }
    }

    private static function queue(string $tag): void
    {
        if (! config('services.frontend.revalidate_secret')) {
            return;   // not set up (tests, local without the website): nothing to refresh
        }
        self::$pending[$tag] = true;
        if (! self::$scheduled) {
            self::$scheduled = true;
            app()->terminating(fn () => self::flush());
        }
    }

    public static function flush(): void
    {
        $tags = array_keys(self::$pending);
        self::$pending = [];
        self::$scheduled = false;
        if (! $tags) {
            return;
        }
        $tags[] = 'sitemap';   // anything saved may add, remove or rename an address: the sitemaps are rebuilt too
        try {
            Http::withHeaders(['x-revalidate-secret' => (string) config('services.frontend.revalidate_secret')])
                ->timeout(3)->post(rtrim((string) config('services.frontend.url'), '/').'/api/revalidate/', ['tags' => $tags]);
        } catch (\Throwable $e) {
            Log::warning('Could not refresh the website cache: '.$e->getMessage());   // the cache simply expires on its own
        }
    }
}
