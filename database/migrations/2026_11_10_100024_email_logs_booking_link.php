<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $t) {
            $t->foreignId('booking_id')->nullable()->after('form_notification_id')->constrained()->nullOnDelete();
            $t->string('kind', 40)->nullable()->after('booking_id');   // e.g. booking_paid, payment_failed, staff_booking_paid
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('booking_id');
            $t->dropColumn('kind');
        });
    }
};
