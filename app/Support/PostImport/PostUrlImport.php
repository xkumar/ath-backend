<?php

namespace App\Support\PostImport;

use App\Models\Author;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Support\PostBody;
use App\Support\TripImport\ImageFetcher;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Import from current site" for the blog: reads a post of the old site and saves it as a DRAFT with a review report.
 * Nothing that exists is changed: a post whose address is already used is refused, and pictures already in the library are reused.
 */
final class PostUrlImport
{
    /** The author given to an imported post unless another one is chosen. */
    public const DEFAULT_AUTHOR = 'Sujan Khatry';

    public static function defaultAuthor(): ?Author
    {
        return Author::whereRaw('lower(name) = ?', [mb_strtolower(self::DEFAULT_AUTHOR)])->orderBy('id')->first();
    }

    public function run(string $url, ?int $authorId = null): Post
    {
        @set_time_limit(300);
        $url = PostExtractor::normalizeUrl($url);
        $slug = basename(rtrim($url, '/'));

        // refuse before anything is downloaded
        $old = Post::withTrashed()->where('slug', $slug)->first();
        if ($old && ! $old->trashed()) {
            throw new RuntimeException("This post is already on the new site (\"{$old->title}\"). Open it from the list to change it.");
        }
        if (\App\Models\Slug::where('slug', $slug)->exists() || Page::withTrashed()->where('slug', $slug)->exists() || Destination::where('slug', $slug)->exists()) {
            throw new RuntimeException("The address /{$slug}/ is already used by a page of the new site, so it cannot be a blog post.");
        }

        try {
            $res = Http::timeout(60)->withUserAgent('Mozilla/5.0 (Ace the Himalaya blog import)')->get($url);
        } catch (\Throwable) {
            throw new RuntimeException('The current site could not be reached. Try again in a moment.');
        }
        if ($res->status() === 404) {
            throw new RuntimeException('That page was not found on the current site. Check the address.');
        }
        if (! $res->successful()) {
            throw new RuntimeException('The current site answered with an error ('.$res->status().'). Try again in a moment.');
        }

        $d = (new PostExtractor)->extract($res->body(), $url);
        $author = $authorId ? Author::find($authorId) : self::defaultAuthor();
        $newCategory = ! empty($d['category']['slug']) && ! PostCategory::where('slug', $d['category']['slug'])->exists();

        $images = new ImageFetcher;
        // a post that was deleted earlier is cleared out for good in the same step, so a failed import leaves it in the trash
        $post = \Illuminate\Support\Facades\DB::transaction(function () use ($old, $images, $d, $author, $url) {
            $old?->forceDelete();

            return (new PostImporter(fn ($ref, $alt) => $images->media($ref, $alt)))->import($d, $author, ['status' => 'draft'], ['imported_from' => $url]);
        });
        $post->timestamps = false;   // saving the report is not a change of the post: it keeps the old page's "modified" date
        $post->forceFill(['import_report' => $this->report($d, $post, $images, $author, $newCategory, (bool) $authorId)])->saveQuietly();

        return $post->fresh();
    }

    private function report(array $d, Post $post, ImageFetcher $images, ?Author $author, bool $newCategory, bool $pickedAuthor): array
    {
        $body = (string) $post->body;
        $found = [
            'Words' => str_word_count(strip_tags($body)),
            'Reading time (minutes)' => PostBody::minutes($body),
            'Headings (h2)' => substr_count($body, '<h2'),
            'Pictures in the text' => substr_count($body, '<img'),
            'Tables' => (int) ($d['tables'] ?? 0),
            'Links to pages of the site' => count($d['links']['internal'] ?? []),
        ];

        $empty = [];
        foreach ([[$post->excerpt, 'Excerpt'], [$post->featured_media_id, 'Cover picture'], [$post->post_category_id, 'Category'], [$post->published_at, 'Publish date'], [$post->body, 'Text'], [$post->seo, 'SEO title and description']] as [$v, $label]) {
            if (blank($v)) {
                $empty[] = $label;
            }
        }

        $check = [];
        $check[] = $author ? 'Author: '.$author->name.($pickedAuthor ? ' (chosen in the form)' : ' (the default for imported posts)') : 'No author: "'.self::DEFAULT_AUTHOR.'" was not found in Website > Authors. Choose one before publishing.';
        $check[] = $post->category ? 'Category: '.$post->category->name.($newCategory ? ' (new: it was created from the old page, check its name and page settings)' : '') : 'No category was found on the page.';
        $lost = substr_count((string) $d['body'], '<img') - substr_count($body, '<img');
        if ($lost > 0) {
            $check[] = "{$lost} picture(s) could not be loaded and were left out of the text.";
        }
        if (! empty($d['embeds'])) {
            $check[] = count($d['embeds']).' embedded video(s) or page(s) became a link, because the editor cannot embed them: '.implode(', ', $d['embeds']);
        }
        if (! empty($d['published_at'])) {
            $check[] = 'The publish date of the old page is kept ('.$post->published_at?->format('j M Y').'). The post is a draft: set it to Published when it is ready.';
        }
        if (str_contains($body, '/storage/') && preg_match('~<a href="/storage/[^"]+\.pdf"~i', $body)) {
            $check[] = 'A PDF linked in the text was copied into the media library.';
        }

        return [
            'source' => $d['source_url'],
            'at' => now()->toIso8601String(),
            'found' => $found,
            'empty' => $empty,
            'images' => ['new' => $images->downloaded, 'reused' => $images->reused, 'failed' => array_values(array_unique($images->failed))],
            'internal_links' => $d['links']['internal'] ?? [],
            'external_links' => count($d['links']['external'] ?? []),
            'check' => $check,
        ];
    }
}
