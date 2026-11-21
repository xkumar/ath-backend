<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceTier extends Model
{
    use \App\Models\Concerns\RefreshesFrontend;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_display' => 'boolean'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
    public function departure(): BelongsTo
    {
        return $this->belongsTo(Departure::class);
    }
}
