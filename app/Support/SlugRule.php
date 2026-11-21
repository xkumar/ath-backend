<?php

namespace App\Support;

use App\Models\Slug;
use Closure;

/** Destinations, activities, pages and posts share one root URL namespace (requirements 2.2). */
class SlugRule
{
    public const RESERVED = ['trip', 'team', 'blog', 'category', 'offers', 'pay', 'compare', 'search', 'api', 'admin', 'storage', 'region', 'reviews', 'sitemap'];

    public static function for(string $type, ?int $ownId): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($type, $ownId) {
            // a reserved word cannot be given to a new page, but a page that already has it (the blog, the team and the reviews pages) can be saved
            $own = $ownId && Slug::where('slug', $value)->where('type', $type)->where('target_id', $ownId)->exists();
            if (! $own && in_array($value, self::RESERVED, true)) {
                $fail('This word is reserved by the site and cannot be used as a URL.');
            }
            $taken = Slug::where('slug', $value)->where(fn ($q) => $q->where('type', '!=', $type)->orWhere('target_id', '!=', $ownId ?? 0))->exists();
            if ($taken) {
                $fail('This URL is already used by another page.');
            }
        };
    }
}
