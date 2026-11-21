<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripMedia extends Model
{
    protected $table = 'trip_media';

    public $timestamps = false;

    protected $guarded = [];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}
