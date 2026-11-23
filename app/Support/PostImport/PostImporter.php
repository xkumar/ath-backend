<?php

namespace App\Support\PostImport;

use App\Models\Author;
use App\Models\Post;
use App\Models\PostCategory;
use Awcodes\Curator\Models\Media;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Saves a post read by PostExtractor. Pictures (and PDFs linked in the text) come through `$media`, which turns an address into a library entry. */
final class PostImporter
{
    /** @param Closure(?string, ?string): ?Media $media */
    public function __construct(private Closure $media) {}

    /** @return array{0: string, 1: int, 2: int} the text with its pictures and PDF links pointing at the library, the number of pictures kept and the number left out */
    public function body(string $html): array
    {
        $kept = 0;
        $lost = 0;
        $media = $this->media;

        $html = preg_replace_callback('~<img\b[^>]*>~i', function ($m) use ($media, &$kept, &$lost) {
            preg_match_all('~(\w+)="([^"]*)"~', $m[0], $a, PREG_SET_ORDER);
            $at = [];
            foreach ($a as $x) {
                $at[$x[1]] = html_entity_decode($x[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            $file = $media($at['src'] ?? null, $at['alt'] ?? null);
            if (! $file) {
                $lost++;

                return '';
            }
            $kept++;
            $w = $at['width'] ?? ($file->width ?: null);
            $h = $at['height'] ?? ($file->height ?: null);
            $alt = trim((string) ($at['alt'] ?? '')) !== '' ? $at['alt'] : (string) $file->alt;

            return '<img src="/storage/'.e(ltrim($file->path, '/')).'" alt="'.e($alt).'"'.($w && $h ? ' width="'.(int) $w.'" height="'.(int) $h.'"' : '').'>';
        }, $html) ?? $html;

        // a PDF or picture of the old site's uploads that the text links to comes along
        $html = preg_replace_callback('~<a href="(/wp-content/uploads/[^"]+\.(?:pdf|jpe?g|png|webp))"~i', function ($m) use ($media) {
            $file = $media('https://www.acethehimalaya.com'.$m[1], null);

            return $file ? '<a href="/storage/'.e(ltrim($file->path, '/')).'"' : $m[0];
        }, $html) ?? $html;

        return [$html, $kept, $lost];
    }

    public function import(array $d, ?Author $author, array $o = [], array $extra = []): Post
    {
        $slug = Str::slug($d['slug'] ?? $d['title'] ?? '');
        if ($slug === '' || blank($d['title'] ?? null)) {
            throw new RuntimeException('The post has no title.');
        }
        $media = $this->media;
        $status = ($o['status'] ?? 'draft') === 'published' ? 'published' : 'draft';

        return DB::transaction(function () use ($d, $author, $slug, $media, $status, $extra) {
            [$body] = $this->body((string) ($d['body'] ?? ''));

            $category = null;
            if (! empty($d['category']['slug'])) {
                $category = PostCategory::firstOrCreate(['slug' => $d['category']['slug']], ['name' => $d['category']['name'] ?: Str::headline($d['category']['slug'])]);
            }
            $cover = ! empty($d['featured']['url']) ? $media($d['featured']['url'], $d['featured']['alt'] ?? $d['title']) : null;

            $post = Post::create(array_merge([
                'title' => $d['title'],
                'slug' => $slug,
                'excerpt' => ($d['excerpt'] ?? '') ?: null,
                'body' => $body ?: null,
                'status' => $status,
                'published_at' => ! empty($d['published_at']) ? Carbon::parse($d['published_at'])->utc() : null,
                'post_category_id' => $category?->id,
                'author_id' => $author?->id,
                'featured_media_id' => $cover?->id,
                'seo' => ! empty(array_filter((array) ($d['seo'] ?? []))) ? $d['seo'] : null,
            ], $extra));
            if ($category) {
                $post->categories()->syncWithoutDetaching([$category->id]);
            }
            if (! empty($d['updated_at'])) {
                DB::table('posts')->where('id', $post->id)->update(['updated_at' => Carbon::parse($d['updated_at'])->utc()]);   // keeps the "modified" date of the old page
            }

            return $post->fresh();
        });
    }
}
