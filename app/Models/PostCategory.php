<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PostCategory extends Model implements MenuLinkable
{
    use HasMenuItems;
    use \App\Models\Concerns\RedirectsOnSlugChange;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['has_page' => 'boolean', 'seo' => 'array'];
    }

    protected static function booted(): void
    {
        $refresh = function (self $c) {
            \App\Support\FrontendCache::category($c->slug);
            if ($c->wasChanged('slug') && $c->getOriginal('slug')) {
                \App\Support\FrontendCache::category($c->getOriginal('slug'));
            }
        };
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function trip(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function getMenuTitle(): string
    {
        return (string) $this->name;
    }

    /** Path on the public site (the frontend owns the host). */
    public function getMenuUrl(): string
    {
        return '/category/'.$this->slug.'/';
    }
}
