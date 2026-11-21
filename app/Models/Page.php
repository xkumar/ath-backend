<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Page extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use HasMenuItems;

    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'seo' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // pages share the root URL namespace with destinations, activities and posts
        static::saved(function (self $m) {
            Slug::where('type', 'page')->where('target_id', $m->id)->where('slug', '!=', $m->slug)->delete();
            Slug::updateOrCreate(['slug' => $m->slug], ['type' => 'page', 'target_id' => $m->id]);
        });
        static::deleted(fn (self $m) => Slug::where('type', 'page')->where('target_id', $m->id)->delete());
        // the website shows a saved change at once instead of when its cache expires
        static::saved(function (self $m) {
            \App\Support\FrontendCache::page($m->slug);
            if ($m->wasChanged('slug')) {
                \App\Support\FrontendCache::page($m->getOriginal('slug'));
            }
        });
        static::deleted(fn (self $m) => \App\Support\FrontendCache::page($m->slug));
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published')->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function getMenuTitle(): string
    {
        return (string) $this->title;
    }

    /** Path on the public site (the frontend owns the host). */
    public function getMenuUrl(): string
    {
        return '/'.$this->slug.'/';
    }
}
