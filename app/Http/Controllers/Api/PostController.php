<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Support\InlineText;
use App\Support\PostBody;
use Illuminate\Support\Str;

/** Single blog posts: /api/posts (slugs) and /api/posts/{slug}. */
class PostController extends Controller
{
    private function live()
    {
        return Post::where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function index()
    {
        return response()->json(['data' => $this->live()->pluck('slug')]);
    }

    public function show(string $slug)
    {
        $post = $this->live()->with(['category', 'categories', 'author.photoMedia', 'featuredMedia', 'trips'])->where('slug', $slug)->firstOrFail();
        $body = PostBody::prepare($post->body, true);
        $trips = app(TripController::class);

        $author = $post->author;
        $more = $this->live()->with(['category', 'featuredMedia'])->where('id', '!=', $post->id)
            ->orderByRaw('post_category_id <=> ? desc', [$post->post_category_id])->orderByDesc('published_at')->limit(3)->get();

        return response()->json(['data' => [
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt ?: null,
            'category' => $post->category ? ['name' => $post->category->name, 'slug' => $post->category->slug] : null,
            'categories' => collect([$post->category])->merge($post->categories)->filter()->unique('id')->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug, 'url' => $c->has_page ? '/category/'.$c->slug.'/' : null])->values()->all(),
            'tags' => array_values(array_filter((array) $post->tags)),
            'image' => $post->featuredMedia ? ['url' => $post->featuredMedia->url, 'alt' => $post->featuredMedia->alt, 'caption' => $post->featuredMedia->caption, 'width' => $post->featuredMedia->width, 'height' => $post->featuredMedia->height] : null,
            'published_at' => $post->published_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'word_count' => str_word_count(strip_tags((string) $post->body)),
            'read_minutes' => $body['minutes'],
            'body' => $body['html'],
            'toc' => $body['toc'],
            'faqs_title' => $post->faqs_title ?: null,
            'faqs' => collect((array) $post->faqs)->filter(fn ($f) => ! empty($f['question']) && ! empty($f['answer']))->map(fn ($f) => ['question' => $f['question'], 'answer' => InlineText::paragraphs($f['answer'])])->values()->all(),
            'author' => $author ? [
                'name' => $author->name, 'photo' => $author->photoMedia?->url,
                'bio' => $author->bio ?: null,
            ] : null,
            'trips' => $post->trips->map(fn ($t) => $trips->card($t))->values()->all(),
            'more' => $more->map(fn ($p) => [
                'title' => $p->title, 'url' => '/'.$p->slug.'/', 'excerpt' => $p->excerpt ?: null, 'category' => $p->category?->name, 'image' => $p->featuredMedia?->url,
                'published_at' => $p->published_at?->toIso8601String(), 'read_minutes' => PostBody::prepare($p->body)['minutes'],
            ])->values()->all(),
            'seo' => $post->seo ?? (object) [],
        ]]);
    }
}
