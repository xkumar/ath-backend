<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fields the HBL checkout form collects, and what we need to follow a payment through the bank.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_travelers', function (Blueprint $t) {
            $t->string('gender', 20)->nullable()->after('email');
            $t->text('date_of_birth')->nullable()->after('gender');      // encrypted by the model
            $t->string('phone', 40)->nullable()->after('date_of_birth');
            $t->string('nationality', 80)->nullable()->after('phone');
            $t->text('passport_number')->nullable()->after('nationality'); // encrypted by the model
        });

        Schema::table('bookings', function (Blueprint $t) {
            $t->timestamp('terms_accepted_at')->nullable()->after('notes');
            $t->string('terms_accepted_ip', 45)->nullable()->after('terms_accepted_at');
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->string('payment_url', 2048)->nullable()->after('provider_ref');   // HBL hosted page returned for this attempt
            $t->string('failure_reason')->nullable()->after('status');
            $t->timestamp('callback_at')->nullable()->after('paid_at');           // verified bank callback received
            $t->timestamp('last_inquiry_at')->nullable()->after('callback_at');   // last time we asked the bank
            $t->unsignedTinyInteger('inquiry_attempts')->default(0)->after('last_inquiry_at');
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $t) {
            $t->dropIndex(['status', 'created_at']);
            $t->dropColumn(['payment_url', 'failure_reason', 'callback_at', 'last_inquiry_at', 'inquiry_attempts']);
        });
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['terms_accepted_at', 'terms_accepted_ip']));
        Schema::table('booking_travelers', fn (Blueprint $t) => $t->dropColumn(['gender', 'date_of_birth', 'phone', 'nationality', 'passport_number']));
    }
};
