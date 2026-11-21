<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Region extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use HasMenuItems;

    use SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        // A region lives at the root of the site, like a destination or an activity (/everest-region-treks/): keep the shared URL registry in step with its slug.
        static::saved(function (self $m) {
            \App\Models\Slug::where('type', 'region')->where('target_id', $m->id)->where('slug', '!=', $m->slug)->delete();
            \App\Models\Slug::updateOrCreate(['slug' => $m->slug], ['type' => 'region', 'target_id' => $m->id]);
        });
        static::saved(function (self $m) {
            \App\Support\FrontendCache::region($m->slug);
            if ($m->wasChanged('slug')) {
                \App\Support\FrontendCache::region($m->getOriginal('slug'));
            }
        });
        static::deleted(function (self $m) {
            \App\Models\Slug::where('type', 'region')->where('target_id', $m->id)->delete();
            \App\Support\FrontendCache::region($m->slug);
        });
    }

    protected function casts(): array
    {
        return [
            'seo' => 'array',
            'content' => 'array',
            'faqs' => 'array',
        ];
    }

    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'region_trip', 'region_id', 'trip_id')->withPivot('sort');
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

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }
}
