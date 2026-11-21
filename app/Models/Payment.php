<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'provider_data' => 'array',
            'needs_review' => 'boolean',
            'paid_at' => 'datetime',
            'callback_at' => 'datetime',
            'last_inquiry_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
    public function logs(): HasMany
    {
        return $this->hasMany(PaymentLog::class);
    }
}
