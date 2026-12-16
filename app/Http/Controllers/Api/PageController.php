<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\PageTemplates\PageTemplates;

/** Pages made in Pages (admin): the page's own fields, its SEO, and the extra data its template needs. */
class PageController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Page::published()->pluck('slug')]);
    }

    public function show(string $slug)
    {
        $page = Page::published()->where('slug', $slug)->firstOrFail();
        $template = PageTemplates::ALL[$page->template] ?? PageTemplates::ALL['default'];

        return response()->json(['data' => [
            'title' => $page->title,
            'slug' => $page->slug,
            'template' => array_key_exists($page->template, PageTemplates::ALL) ? $page->template : 'default',
            'content' => (object) array_merge($template::defaults(), array_filter($page->sections ?? [], fn ($v) => $v !== null && $v !== '' && $v !== '<p></p>')),
            'seo' => $page->seo ?? (object) [],
            'data' => $template::data($page),
        ]]);
    }
}
