<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Region;
use App\Models\TeamMember;
use App\Models\Trip;
use Awcodes\Curator\Models\Media;
use Illuminate\Support\Collection;

/**
 * Every public address with its last change, for the frontend's sitemap.xml.
 * The sitemap is an index of smaller ones, one for each kind of page (pages, trips, destinations, blog posts, blog categories...) and one for the
 * pictures of each kind (an image sitemap), like the big travel sites do. The frontend turns these lists into XML.
 */
class SitemapController extends Controller
{
    /** The kinds of page, in the order the index lists them. */
    public const TYPES = ['page', 'trip', 'destination', 'activity', 'region', 'post', 'category', 'team'];

    /** The picture sitemaps and the kind of page whose pictures each one holds. */
    public const IMAGE_TYPES = ['images-trips' => 'trip', 'images-posts' => 'post', 'images-destinations' => 'destination', 'images-team' => 'team'];

    private function row(string $path, $at): array
    {
        return ['path' => $path, 'lastmod' => $at?->toIso8601String()];
    }

    /** @return Collection<int, array{path: string, lastmod: ?string}> */
    private function entries(string $type): Collection
    {
        $posts = fn () => Post::where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));

        return match ($type) {
            'page' => collect([$this->row('/', null), $this->row('/site-map/', null)])->merge(Page::published()->get(['slug', 'updated_at', 'seo'])->reject(fn ($p) => ! empty($p->seo['noindex']))->map(fn ($p) => $this->row('/'.$p->slug.'/', $p->updated_at))),
            'trip' => Trip::published()->get(['slug', 'updated_at', 'seo'])->reject(fn ($t) => ! empty($t->seo['noindex']))->map(fn ($t) => $this->row('/trip/'.$t->slug.'/', $t->updated_at)),
            'destination' => Destination::where('is_active', true)->get(['slug', 'updated_at'])->map(fn ($d) => $this->row('/'.$d->slug.'/', $d->updated_at)),
            'activity' => Activity::where('is_active', true)->get(['slug', 'updated_at'])->map(fn ($a) => $this->row('/'.$a->slug.'/', $a->updated_at)),
            'region' => Region::get(['slug', 'updated_at'])->map(fn ($r) => $this->row('/'.$r->slug.'/', $r->updated_at)),
            'team' => TeamMember::where('is_active', true)->get(['slug', 'updated_at'])->map(fn ($t) => $this->row('/team/'.$t->slug.'/', $t->updated_at)),
            'post' => $posts()->get(['slug', 'updated_at'])->map(fn ($p) => $this->row('/'.$p->slug.'/', $p->updated_at)),
            'category' => PostCategory::where('has_page', true)->get(['id', 'slug', 'updated_at', 'seo'])
                ->reject(fn ($c) => ! empty($c->seo['noindex']) || ! Post::where('status', 'published')->inCategory($c->id)->exists())
                ->map(fn ($c) => $this->row('/category/'.$c->slug.'/', $c->updated_at)),
            default => collect(),
        };
    }

    /** The one flat list of every address (what /api/sitemap has always returned). */
    public function index()
    {
        // the order of the old single sitemap: home, trips, pages, destinations, activities, regions, team, blog categories, posts
        $page = $this->entries('page');

        return response()->json(['data' => collect([$page->first()])
            ->merge($this->entries('trip'))->merge($page->slice(1))->merge($this->entries('destination'))->merge($this->entries('activity'))
            ->merge($this->entries('region'))->merge($this->entries('team'))->merge($this->entries('category'))->merge($this->entries('post'))->values()]);
    }

    /** The sitemaps the index lists: name ("trip", "images-trips"...), the day of the latest change and how many addresses it holds. */
    public function types()
    {
        $out = [];
        foreach (self::TYPES as $type) {
            $e = $this->entries($type);
            if ($e->isNotEmpty()) {
                $out[] = ['name' => $type, 'lastmod' => $e->pluck('lastmod')->filter()->max(), 'count' => $e->count()];
            }
        }
        foreach (self::IMAGE_TYPES as $name => $type) {
            $n = $this->images($type)->count();
            if ($n) {
                $out[] = ['name' => $name, 'lastmod' => null, 'count' => $n];
            }
        }

        return response()->json(['data' => $out]);
    }

    /** One sitemap: the addresses of a kind of page, or (images-...) the pages of that kind with their pictures. */
    public function show(string $type)
    {
        if (isset(self::IMAGE_TYPES[$type])) {
            return response()->json(['data' => $this->images(self::IMAGE_TYPES[$type])->values()]);
        }
        abort_unless(in_array($type, self::TYPES, true), 404);

        return response()->json(['data' => $this->entries($type)->values()]);
    }

    private function picture(?Media $m): ?array
    {
        if (! $m || blank($m->path) || ! in_array(strtolower((string) $m->ext), ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'], true)) {
            return null;
        }

        return ['path' => '/storage/'.ltrim($m->path, '/'), 'title' => trim((string) ($m->title ?: $m->alt)) ?: null, 'caption' => trim((string) ($m->caption ?: $m->alt)) ?: null];
    }

    /** @return Collection<int, array{path: string, images: list<array{path: string, title: ?string, caption: ?string}>}> pages that have at least one picture */
    private function images(string $type): Collection
    {
        $one = fn ($path, $media) => ['path' => $path, 'images' => array_values(array_filter([$this->picture($media)]))];
        $rows = match ($type) {
            'trip' => Trip::published()->with(['cardImage', 'galleryMedia'])->get()->reject(fn ($t) => ! empty($t->seo['noindex']))->map(fn ($t) => ['path' => '/trip/'.$t->slug.'/', 'images' => collect([$t->cardImage])->merge($t->galleryMedia)->map(fn ($m) => $this->picture($m))->filter()->unique('path')->values()->all()]),
            'post' => Post::where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))->with('featuredMedia')->get()->map(fn ($p) => $one('/'.$p->slug.'/', $p->featuredMedia)),
            'destination' => collect()
                ->merge(Destination::where('is_active', true)->with('heroMedia')->get()->map(fn ($d) => $one('/'.$d->slug.'/', $d->heroMedia)))
                ->merge(Activity::where('is_active', true)->with('heroMedia')->get()->map(fn ($a) => $one('/'.$a->slug.'/', $a->heroMedia)))
                ->merge(Region::with('heroMedia')->get()->map(fn ($r) => $one('/'.$r->slug.'/', $r->heroMedia))),
            'team' => TeamMember::where('is_active', true)->with('photoMedia')->get()->map(fn ($t) => $one('/team/'.$t->slug.'/', $t->photoMedia)),
            default => collect(),
        };

        return $rows->filter(fn ($r) => $r['images'])->values();
    }

    /**
     * The "Site Map" page people read (/site-map/): company pages, every destination with its activities, trips and regions, and the blog.
     * Built from the same published content as the XML sitemaps, so it never goes out of date.
     */
    public function page()
    {
        $link = fn (string $title, string $path) => ['title' => $title, 'url' => $path];
        $trips = Trip::published()->with('moreActivities:activities.id')->orderBy('title')->get(['id', 'title', 'slug', 'destination_id', 'activity_id']);
        $tripLink = fn ($t) => $link($t->title, '/trip/'.$t->slug.'/');
        $regions = Region::orderBy('sort')->orderBy('name')->get(['name', 'slug', 'destination_id']);

        $destinations = Destination::where('is_active', true)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'slug'])->map(function ($d) use ($trips, $tripLink, $link, $regions) {
            $activities = Activity::where('is_active', true)->where('destination_id', $d->id)->orderBy('sort')->orderBy('name')->get(['id', 'name', 'slug']);
            $own = $trips->where('destination_id', $d->id);

            return [
                'name' => $d->name, 'url' => '/'.$d->slug.'/',
                'activities' => $activities->map(fn ($a) => ['name' => $a->name, 'url' => '/'.$a->slug.'/', 'trips' => $own->filter(fn ($t) => in_array($a->id, $t->activityIds(), true))->map($tripLink)->values()->all()])->values()->all(),
                'regions' => $regions->where('destination_id', $d->id)->map(fn ($r) => $link($r->name, '/'.$r->slug.'/'))->values()->all(),
                'more_trips' => $own->reject(fn ($t) => $activities->pluck('id')->intersect($t->activityIds())->isNotEmpty())->map($tripLink)->values()->all(),   // trips that belong to no activity of the destination
            ];
        })->values();

        $shown = $destinations->flatMap(fn ($d) => collect($d['activities'])->flatMap(fn ($a) => $a['trips'])->merge($d['more_trips']))->pluck('url');
        $loose = $trips->map($tripLink)->reject(fn ($t) => $shown->contains($t['url']))->values()->all();   // a trip with no destination

        $posts = Post::where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))->orderByDesc('published_at')->get(['title', 'slug']);
        $categories = PostCategory::where('has_page', true)->orderBy('sort')->orderBy('name')->get(['name', 'slug'])
            ->reject(fn ($c) => ! empty($c->seo['noindex']))->map(fn ($c) => $link($c->name, '/category/'.$c->slug.'/'))->values()->all();

        return response()->json(['data' => [
            'company' => Page::published()->where('slug', '!=', 'site-map')->orderBy('title')->get(['title', 'slug'])->map(fn ($p) => $link($p->title, '/'.$p->slug.'/'))->values()->all(),
            'destinations' => $destinations->all(),
            'more_trips' => $loose,
            'blog' => ['url' => '/blog/', 'categories' => $categories, 'posts' => $posts->map(fn ($p) => $link($p->title, '/'.$p->slug.'/'))->values()->all()],
        ]]);
    }
}
