<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomepageSection extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        // a change in Homepage Sections shows on the website at once
        static::saved(fn () => \App\Support\FrontendCache::home());
        static::deleted(fn () => \App\Support\FrontendCache::home());
    }

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
