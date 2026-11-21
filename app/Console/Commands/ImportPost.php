<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\PostCategory;
use Awcodes\Curator\Models\Media;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Imports a blog post read from the current website by tools/extract_post.py (the images are already under storage/app/public/blog/<slug>/). */
class ImportPost extends Command
{
    protected $signature = 'posts:import {json : post.json written by tools/extract_post.py}';

    protected $description = 'Create or update a blog post from an extracted post.json';

    public function handle(): int
    {
        $d = json_decode(file_get_contents($this->argument('json')), true);
        $category = $d['category'] ? PostCategory::firstOrCreate(['slug' => Str::slug($d['category'])], ['name' => $d['category']]) : null;

        $media = null;
        if (! empty($d['featured']['path'])) {
            $path = ltrim(Str::after($d['featured']['path'], '/storage/'), '/');
            $media = \App\Support\MediaImporter::fromPath($path, $d['featured']['alt'] ?: $d['title'], true);   // a picture already in the library is used as it is
        }

        $post = Post::withTrashed()->firstOrNew(['slug' => $d['slug']]);
        $post->fill([
            'title' => $d['title'], 'excerpt' => $d['excerpt'], 'body' => $d['body'], 'status' => 'published',
            'published_at' => Carbon::parse($d['published_at'])->utc(), 'post_category_id' => $category?->id,
            'featured_media_id' => $media?->id ?? $post->featured_media_id,
            'seo' => ['title' => $d['seo']['title'] ?? null, 'description' => $d['seo']['description'] ?? null],
        ]);
        $post->deleted_at = null;
        $post->save();
        if (! empty($d['updated_at'])) {
            DB::table('posts')->where('id', $post->id)->update(['updated_at' => Carbon::parse($d['updated_at'])->utc()]);   // keeps the "modified" date of the source
        }

        $this->info("Imported {$post->slug} (post {$post->id}), ".str_word_count(strip_tags($d['body'])).' words.');

        return self::SUCCESS;
    }
}
