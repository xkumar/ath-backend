<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PromoCode extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    /** The codes with this name that can be used on a trip: the ones made for it, else those for every trip. Several trips can share a name. */
    public static function matching(string $code, int $tripId)
    {
        $offerId = Trip::whereKey($tripId)->value('season_offer_id');   // a code made inside an offer only works on that offer's trips

        return static::where('is_active', true)->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($code))])->get()
            ->filter(fn ($p) => ! $p->season_offer_id || (int) $p->season_offer_id === (int) $offerId)
            ->filter(fn ($p) => ! $p->scope || in_array($tripId, array_map('intval', $p->scope), true))
            ->sortBy(fn ($p) => $p->scope ? 0 : 1)->values();
    }

    /**
     * Is there any code a traveller could use on this trip right now? The booking form only asks for a promo code then.
     * Same rules as at checkout that do not depend on the booking: switched on, within its dates, made for this trip (or all),
     * its offer (if it has one) is this trip's and running, and not fully used.
     */
    public static function availableFor(Trip $trip): bool
    {
        $offerId = $trip->liveOffer()?->id;

        return static::where('is_active', true)->get()->contains(fn (self $p) => (! $p->starts_at || ! $p->starts_at->isFuture())
            && (! $p->ends_at || ! $p->ends_at->isPast())
            && (! $p->season_offer_id || (int) $p->season_offer_id === (int) $offerId)
            && (! $p->scope || in_array((int) $trip->id, array_map('intval', $p->scope), true))
            && (! $p->max_uses || $p->used_count < $p->max_uses));
    }

    /** A per-person price in whole dollars after this code (percent off, or a USD amount off). */
    public function priceFor(int $dollars): int
    {
        return max(0, $this->type === 'fixed' ? $dollars - (int) $this->value : (int) round($dollars * (100 - $this->value) / 100));
    }

    public function label(): string
    {
        return $this->type === 'fixed' ? 'USD '.number_format($this->value).' off' : $this->value.'% off';
    }

    public function seasonOffer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SeasonOffer::class);
    }

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }
}
