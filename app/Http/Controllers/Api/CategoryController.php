<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostCategory;
use App\Support\PostBody;
use Illuminate\Http\JsonResponse;

/** A blog category page (/category/everest-base-camp-trek/): its title and intro, its articles and the other category pages. */
class CategoryController extends Controller
{
    private function live()
    {
        return Post::where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** The slugs of the categories that have a page (also tells the frontend where to redirect the others). */
    public function index(): JsonResponse
    {
        return response()->json(['data' => PostCategory::where('has_page', true)->orderBy('slug')->pluck('slug')]);
    }

    public function show(string $slug): JsonResponse
    {
        $c = PostCategory::where('has_page', true)->where('slug', $slug)->with('trip')->firstOrFail();
        $posts = $this->live()->with(['category', 'featuredMedia'])->inCategory($c->id)->orderByDesc('published_at')->orderByDesc('id')->limit(200)->get();
        $title = $c->title ?: $c->name;

        return response()->json(['data' => [
            'name' => $c->name,
            'slug' => $c->slug,
            'title' => $title,
            'intro' => $c->intro ?: null,
            'trip' => $c->trip && $c->trip->status === 'published' ? app(TripController::class)->card($c->trip) : null,
            'categories' => self::chips(),
            'posts' => $posts->map(fn ($p) => [
                'title' => $p->title, 'url' => '/'.$p->slug.'/', 'excerpt' => $p->excerpt ?: null,
                'category' => $p->category ? ['name' => $p->category->name, 'slug' => $p->category->slug] : ['name' => $c->name, 'slug' => $c->slug],
                'image' => $p->featuredMedia ? ['url' => $p->featuredMedia->url, 'alt' => $p->featuredMedia->alt ?: $p->title] : null,
                'published_at' => $p->published_at?->toIso8601String(), 'read_minutes' => PostBody::minutes($p->body),
            ])->values(),
            'seo' => $c->seo ?? (object) [],
        ]]);
    }

    /** The chips of the blog: every category that has at least one article. One with a page links to it (`url`); the others only filter the list. */
    public static function chips(): array
    {
        return PostCategory::orderBy('sort')->orderBy('name')->get()
            ->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'count' => Post::where('status', 'published')->inCategory($c->id)->count(), 'url' => $c->has_page ? '/category/'.$c->slug.'/' : null])
            ->filter(fn ($c) => $c['count'] > 0)->values()->all();
    }
}
