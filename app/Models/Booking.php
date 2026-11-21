<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Booking extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'terms_accepted_at' => 'datetime',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
    public function departure(): BelongsTo
    {
        return $this->belongsTo(Departure::class)->withTrashed();   // a removed departure still shows on its bookings
    }
    public function travelers(): HasMany
    {
        return $this->hasMany(BookingTraveler::class);
    }
    public function addons(): HasMany
    {
        return $this->hasMany(BookingAddon::class);
    }
    /** A booking whose payment failed or was cancelled and that has not been paid: the team has to contact the traveler. */
    public function requiresFollowUp(): bool
    {
        return $this->status === 'pending' && $this->payments->contains('status', 'failed') && ! $this->payments->contains('status', 'captured');
    }

    public function scopeNeedsFollowUp($q)
    {
        return $q->where('status', 'pending')->whereHas('payments', fn ($p) => $p->where('status', 'failed'))->whereDoesntHave('payments', fn ($p) => $p->where('status', 'captured'));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }
    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class);
    }
}
