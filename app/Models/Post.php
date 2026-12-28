<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use HasMenuItems;

    use SoftDeletes;

    protected static function booted(): void
    {
        // a post that is published without a date gets the moment it was published
        static::saving(function (Post $post) {
            if ($post->status === 'published' && blank($post->published_at)) {
                $post->published_at = now();
            }
        });
    }

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'seo' => 'array',
            'tags' => 'array',
            'faqs' => 'array',
            'import_report' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** Every category of the article; the first one is its main category (`category`, shown on the card). */
    public function categories(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(PostCategory::class, 'post_post_category');
    }

    /** Articles in a category, as the main category or as one of the other categories. */
    public function scopeInCategory($q, int $categoryId)
    {
        return $q->where(fn ($w) => $w->where('post_category_id', $categoryId)->orWhereHas('categories', fn ($c) => $c->where('post_categories.id', $categoryId)));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PostCategory::class, 'post_category_id');
    }
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class, 'author_id');
    }
    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'post_trip', 'post_id', 'trip_id');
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

    public function featuredMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'featured_media_id');
    }
}
