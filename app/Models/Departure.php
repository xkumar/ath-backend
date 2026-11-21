<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Departure extends Model
{
    use \App\Models\Concerns\RefreshesFrontend;

    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'price_override_cents' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
    public function priceTiers(): HasMany
    {
        return $this->hasMany(PriceTier::class)->orderBy('min_pax');
    }
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** A departure only has a seat limit when one is set: 0 (or empty) means anyone can book any number of seats. */
    public function hasSeatLimit(): bool
    {
        return (int) $this->capacity > 0;
    }

    /** Seats still free, or null when the departure has no seat limit. */
    public function seatsLeft(): ?int
    {
        return $this->hasSeatLimit() ? max(0, $this->capacity - $this->seats_booked) : null;
    }

    /** Departures that can still be booked: they start at least `$days` days from today (Nepal time). */
    public function scopeBookable($q, int $days)
    {
        return $q->whereDate('start_date', '>=', \App\Support\Dates::now()->addDays(max(0, $days))->toDateString());
    }

    public function scopeUpcoming($q)
    {
        return $q->whereDate('start_date', '>=', \App\Support\Dates::today());
    }
}
