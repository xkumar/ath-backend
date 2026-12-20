<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Activity extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use HasMenuItems;

    use SoftDeletes;

    protected $guarded = [];

    /** The trips that have another activity as their main one but are also shown here. */
    public function moreTrips(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'activity_trip', 'activity_id', 'trip_id');
    }

    protected static function booted(): void
    {
        // Keep the shared root-URL registry in step with this record's slug.
        static::saved(function (self $m) {
            \App\Models\Slug::where('type', 'activity')->where('target_id', $m->id)->where('slug', '!=', $m->slug)->delete();
            \App\Models\Slug::updateOrCreate(['slug' => $m->slug], ['type' => 'activity', 'target_id' => $m->id]);
        });
        static::saved(function (self $m) {
            \App\Support\FrontendCache::activity($m->slug);
            if ($m->wasChanged('slug')) {
                \App\Support\FrontendCache::activity($m->getOriginal('slug'));
            }
        });
        static::deleted(function (self $m) {
            \App\Models\Slug::where('type', 'activity')->where('target_id', $m->id)->delete();
            \App\Support\FrontendCache::activity($m->slug);
        });
    }

    protected function casts(): array
    {
        return [
            'seo' => 'array',
            'is_active' => 'boolean',
            'region_ids' => 'array',
            'content' => 'array',
            'faqs' => 'array',
        ];
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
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
