<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingTraveler extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'details_encrypted' => 'encrypted:array',
            'date_of_birth' => 'encrypted',
            'passport_number' => 'encrypted',
            'is_lead' => 'boolean',
            'details_completed_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
