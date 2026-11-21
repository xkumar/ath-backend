<?php

use App\Models\EmailTemplate;
use Illuminate\Database\Migrations\Migration;

/** The traveler's confirmation no longer carries a booking reference (the sales team sends it later): take it out of the subject, unless the text was edited. */
return new class extends Migration
{
    public function up(): void
    {
        EmailTemplate::where('key', 'booking_paid')->where('subject', 'Your deposit is received: {trip} ({booking_reference})')->update(['subject' => 'Your deposit is received: {trip}']);
    }

    public function down(): void
    {
        EmailTemplate::where('key', 'booking_paid')->where('subject', 'Your deposit is received: {trip}')->update(['subject' => 'Your deposit is received: {trip} ({booking_reference})']);
    }
};
