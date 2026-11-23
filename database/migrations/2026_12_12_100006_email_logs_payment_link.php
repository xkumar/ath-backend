<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $t) {
            $t->foreignId('payment_id')->nullable()->after('booking_id')->constrained()->nullOnDelete();   // emails about a payment that has no booking (the /pay/ page)
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', fn (Blueprint $t) => $t->dropConstrainedForeignId('payment_id'));
    }
};
