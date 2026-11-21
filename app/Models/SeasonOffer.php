<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SeasonOffer extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** "11% off" or "USD 100 off"; null when the offer shows no discount. */
    public function discountLabel(): ?string
    {
        if (! $this->discount_type || ! $this->discount_value) {
            return null;
        }

        return $this->discount_type === 'fixed' ? 'USD '.number_format($this->discount_value).' off' : $this->discount_value.'% off';
    }

    /** A per-person price after this offer's discount, in whole dollars (percent off, or a fixed USD amount off). */
    public function applyTo(int $dollars): int
    {
        if (! $this->discount_type || ! $this->discount_value) {
            return $dollars;
        }

        return max(0, $this->discount_type === 'fixed' ? $dollars - (int) $this->discount_value : (int) round($dollars * (100 - $this->discount_value) / 100));
    }

    public function trips(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function promoCodes(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PromoCode::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->where('starts_at', '<=', now())->where('ends_at', '>=', now());
    }
}
