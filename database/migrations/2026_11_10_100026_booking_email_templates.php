<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The booking and payment emails, editable in the dashboard. The defaults live in App\Payments\EmailDefaults. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::create('email_templates', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();       // booking_paid | staff_booking_paid | payment_failed
            $t->string('name');
            $t->string('description')->nullable(); // when it is sent
            $t->string('audience', 10);            // customer | staff
            $t->string('to', 500);                 // addresses and merge tags, comma separated
            $t->string('reply_to', 255)->nullable();
            $t->string('subject');
            $t->longText('body');                  // HTML with merge tags
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');
    }
};
