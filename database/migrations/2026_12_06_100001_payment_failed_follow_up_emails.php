<?php

use App\Models\EmailTemplate;
use App\Payments\EmailDefaults;
use Illuminate\Database\Migrations\Migration;

/**
 * A failed or cancelled payment now tells the traveler "we have your information, our team will contact you with an alternative payment method"
 * (no retry button) and alerts the team. The traveler's text is replaced only while it is still the old wording; the team's template is added.
 */
return new class extends Migration
{
    public function up(): void
    {
        $old = EmailTemplate::where('key', 'payment_failed')->first();
        if ($old && str_contains((string) $old->body, '{retry_button}')) {
            $new = EmailDefaults::get('payment_failed');
            $old->update(['subject' => $new['subject'], 'body' => $new['body'], 'description' => $new['description']]);
        }
        EmailTemplate::forKey('staff_payment_failed');
    }

    public function down(): void
    {
        EmailTemplate::where('key', 'staff_payment_failed')->delete();
    }
};
