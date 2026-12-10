<?php

namespace App\Models;

use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItineraryDay extends Model
{
    use \App\Models\Concerns\RefreshesFrontend;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'media_ids' => 'array',
            'photo_ids' => 'array',
            'meal_options' => 'array',
            'altitudes' => 'array',
            'activities' => 'array',
            'videos' => 'array',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return \Illuminate\Support\Collection<int, Media> photos in the chosen order */
    public function photoMedia(): \Illuminate\Support\Collection
    {
        $ids = $this->photo_ids ?? [];
        $media = Media::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $media[$id] ?? null)->filter()->values();
    }
}
