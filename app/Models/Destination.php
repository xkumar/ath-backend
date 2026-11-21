<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Destination extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use HasMenuItems;

    use SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        // Keep the shared root-URL registry in step with this record's slug.
        static::saved(function (self $m) {
            \App\Models\Slug::where('type', 'destination')->where('target_id', $m->id)->where('slug', '!=', $m->slug)->delete();
            \App\Models\Slug::updateOrCreate(['slug' => $m->slug], ['type' => 'destination', 'target_id' => $m->id]);
        });
        static::saved(function (self $m) {
            \App\Support\FrontendCache::destination($m->slug);
            if ($m->wasChanged('slug')) {
                \App\Support\FrontendCache::destination($m->getOriginal('slug'));
            }
        });
        static::deleted(function (self $m) {
            \App\Models\Slug::where('type', 'destination')->where('target_id', $m->id)->delete();
            \App\Support\FrontendCache::destination($m->slug);
        });
    }

    protected function casts(): array
    {
        return [
            'seo' => 'array',
            'is_active' => 'boolean',
            'featured_trip_ids' => 'array',
            'guide' => 'array',
            'faqs' => 'array',
            'deposit_percent' => 'decimal:2',
        ];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderBy('sort');
    }
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class)->orderBy('sort');
    }

    public function getMenuTitle(): string
    {
        return (string) $this->name;
    }

    /** Path on the public site (the frontend owns the host). */
    public function getMenuUrl(): string
    {
        return '/'.$this->slug.'/';
    }

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }
}
