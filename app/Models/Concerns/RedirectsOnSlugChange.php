<?php

namespace App\Models\Concerns;

use App\Models\Redirect;

/** When the slug of a trip, page, post, destination, activity or region is changed, the old address becomes a 301 to the new one. */
trait RedirectsOnSlugChange
{
    protected static function bootRedirectsOnSlugChange(): void
    {
        static::saved(function ($m) {
            $old = $m->getOriginal('slug');
            if (! $old || ! $m->wasChanged('slug')) {
                return;   // a new record has no old address
            }
            $before = $m->replicate();
            $before->slug = $old;
            Redirect::moved($before->getMenuUrl(), $m->getMenuUrl());
        });
    }
}
