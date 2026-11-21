<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Support\PostBody;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/** The blog landing page (designed in docs/mockups/blog.html): the title with a search box, the category chips and the cards of every published post (the first one large). An optional banner picture can sit above. */
class BlogTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Blog from the Himalayas',
        'intro' => 'Trek guides, seasons, safety and stories from our guides and travellers in Nepal, Bhutan and Tibet.',
        'empty_text' => 'No articles have been published yet. Please check back soon.',
    ];

    public static function label(): string
    {
        return 'Blog';
    }

    public static function fields(): array
    {
        return [
            CuratorPicker::make('sections.banner_media_id')->label('Banner image (optional)')->columnSpanFull()
                ->helperText('A wide picture across the top of the page, cropped to 3:1 (for example 2400 x 800 pixels). Leave empty for no banner.'),
            TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
            Textarea::make('sections.intro')->label('Short text under the title')->rows(2)->placeholder(self::DEFAULTS['intro'])->columnSpanFull(),
            Textarea::make('sections.empty_text')->label('Text when there are no posts')->rows(2)->placeholder(self::DEFAULTS['empty_text'])->columnSpanFull(),
            Placeholder::make('blog_note')->label('')->content('The posts are written under Website > Posts and the chips are the post categories (Website > Post categories).')->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $banner = ($id = ($page->sections['banner_media_id'] ?? null)) ? Media::find(is_array($id) ? ($id[0] ?? null) : $id) : null;
        $posts = Post::with(['category', 'categories', 'featuredMedia'])->where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(200)->get();
        $cats = \App\Http\Controllers\Api\CategoryController::chips();   // the chips link to the category pages

        return [
            'banner' => $banner ? ['url' => $banner->url, 'alt' => $banner->alt ?: ($page->title), 'width' => $banner->width, 'height' => $banner->height] : null,
            'categories' => $cats,
            'posts' => $posts->map(fn ($p) => [
                'title' => $p->title, 'url' => '/'.$p->slug.'/', 'excerpt' => $p->excerpt ?: null,
                'category' => $p->category ? ['name' => $p->category->name, 'slug' => $p->category->slug] : null,
                'category_slugs' => collect([$p->category])->merge($p->categories)->filter()->pluck('slug')->unique()->values(),
                'image' => $p->featuredMedia ? ['url' => $p->featuredMedia->url, 'alt' => $p->featuredMedia->alt ?: $p->title] : null,
                'published_at' => $p->published_at?->toIso8601String(), 'read_minutes' => PostBody::minutes($p->body),
            ])->values(),
        ];
    }
}
