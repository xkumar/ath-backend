<?php

namespace App\Payments;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Str;

class BookingRefs
{
    public static function booking(): string
    {
        do {
            $r = 'ATH-'.strtoupper(Str::random(6));
        } while (Booking::withTrashed()->where('reference', $r)->exists());

        return $r;
    }

    public static function payment(): string
    {
        do {
            $r = 'PAY-'.now()->format('ymd').'-'.strtoupper(Str::random(5));
        } while (Payment::withTrashed()->where('reference', $r)->exists());

        return $r;
    }
}
