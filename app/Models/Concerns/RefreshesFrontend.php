<?php

namespace App\Models\Concerns;

use App\Models\Trip;
use App\Support\FrontendCache;

/** Put on every model that shows up on a trip page: saving or deleting it refreshes that trip on the website. */
trait RefreshesFrontend
{
    public static function bootRefreshesFrontend(): void
    {
        $refresh = function ($model) {
            $slug = $model instanceof Trip ? $model->slug : $model->trip?->slug;
            FrontendCache::trip($slug);
            if ($model instanceof Trip) {
                FrontendCache::page('find-trips');   // the Find trips page lists every trip
            }
            if ($model instanceof Trip && $model->wasChanged('slug')) {
                FrontendCache::trip($model->getOriginal('slug'));
            }
        };
        static::saved($refresh);
        static::deleted($refresh);
    }
}
