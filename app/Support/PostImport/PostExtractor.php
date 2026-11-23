<?php

namespace App\Support\PostImport;

use App\Support\TripImport\OldPage;
use RuntimeException;

/**
 * Reads one blog post of the current (WordPress) Ace the Himalaya site: title, text, category, dates, cover picture and SEO text.
 * It only reads: the pictures stay as web addresses in the text and are brought in by PostImporter.
 */
final class PostExtractor
{
    /** The post address on the old site, checked: only one-word paths of Ace the Himalaya's own site (/best-time-to-visit-nepal/). */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (! preg_match('~^https?://(?:www\.)?acethehimalaya\.com/([a-z0-9][a-z0-9-]*)/?(?:[?#].*)?$~i', $url, $m)) {
            throw new RuntimeException('Enter the address of a blog post on the current site, like https://www.acethehimalaya.com/best-time-to-visit-nepal/');
        }
        if (in_array(strtolower($m[1]), \App\Support\SlugRule::RESERVED, true)) {
            throw new RuntimeException('That address is not a blog post (it is one of the site\'s own sections).');
        }

        return 'https://www.acethehimalaya.com/'.strtolower($m[1]).'/';
    }

    public function extract(string $html, string $url): array
    {
        $page = new OldPage($html);
        $article = $page->one('article');
        $h1 = $page->one('.blogpost__heading h1') ?? $page->one('article h1') ?? $page->one('h1');
        $title = $h1 ? $page->text($h1) : '';
        if (! $article || $title === '') {
            throw new RuntimeException('This does not look like a blog post of the current site: no article text was found.');
        }

        $clean = new PostCleaner;
        $body = $clean->clean($article);

        $cat = $page->one('.blogpost__heading a[href*="/category/"]') ?? $page->one('a[href*="/category/"]');
        $category = null;
        if ($cat && preg_match('~/category/([a-z0-9-]+)/?~i', $cat->getAttribute('href'), $m)) {
            $category = ['slug' => strtolower($m[1]), 'name' => $page->text($cat) ?: ucwords(str_replace('-', ' ', $m[1]))];
        } elseif ($name = $page->meta('article:section')) {
            $category = ['slug' => \Illuminate\Support\Str::slug($name), 'name' => $name];
        }

        $siteTitle = $page->one('title') ? $page->text($page->one('title')) : '';
        $description = $page->meta('description');
        $lead = $page->text($page->one('.blogpost__leade'));

        return [
            'source_url' => $url,
            'slug' => basename(rtrim($url, '/')),
            'title' => $title,
            'excerpt' => $description ?: ($lead ?: null),
            'lead' => $lead ?: null,
            'body' => $body,
            'category' => $category,
            'published_at' => $page->meta('article:published_time'),
            'updated_at' => $page->meta('article:modified_time'),
            'featured' => ['url' => $page->meta('og:image'), 'alt' => $page->meta('og:image:alt') ?: $title],
            'seo' => ['title' => trim((string) preg_replace('/\s*[|–-]\s*Ace the Himalaya\s*$/iu', '', $siteTitle)) ?: null, 'description' => $description],
            'links' => ['internal' => array_values(array_unique($clean->internalLinks)), 'external' => array_values(array_unique($clean->externalLinks))],
            'embeds' => $clean->embeds,
            'tables' => $clean->tables,
        ];
    }
}
