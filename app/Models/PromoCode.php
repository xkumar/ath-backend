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
