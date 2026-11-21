<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->foreignId('trip_id')->constrained();
            $t->foreignId('departure_id')->nullable()->constrained()->nullOnDelete();
            $t->string('provider', 20);                            // wetravel | hbl | manual
            $t->string('status', 20)->default('pending')->index(); // pending | deposit_paid | balance_paid | cancelled | refunded
            $t->unsignedSmallInteger('pax');
            $t->string('lead_name');
            $t->string('lead_email')->index();
            $t->string('lead_phone', 40)->nullable();
            $t->string('lead_country', 80)->nullable();
            $t->string('source')->nullable();
            $t->text('notes')->nullable();
            $t->char('currency', 3)->default('USD');
            $t->unsignedInteger('total_cents');
            $t->unsignedInteger('deposit_cents');
            $t->unsignedInteger('paid_cents')->default(0);
            $t->string('promo_code')->nullable();
            $t->unsignedInteger('discount_cents')->default(0);
            $t->json('snapshot');                                  // trip title, dates, prices, deposit %, fee % on booking day
            $t->string('traveler_details_token', 64)->nullable()->unique();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('booking_travelers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('email')->nullable();
            $t->boolean('is_lead')->default(false);
            $t->text('details_encrypted')->nullable();             // passport, medical, emergency contact, flights
            $t->timestamp('details_completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('booking_addons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->foreignId('addon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->unsignedSmallInteger('qty')->default(1);
            $t->unsignedInteger('unit_price_cents');
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 30)->unique();
            $t->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20);                                // deposit | balance | pay_page
            $t->unsignedInteger('amount_cents');                   // counts toward the balance
            $t->unsignedInteger('fee_cents')->default(0);          // 4% processing fee
            $t->unsignedInteger('total_cents');
            $t->char('currency', 3)->default('USD');
            $t->string('status', 20)->default('initiated')->index(); // initiated | authorised | captured | failed | refunded
            $t->string('provider', 20);                            // hbl | wetravel | offline
            $t->string('provider_ref')->nullable()->index();
            $t->string('payer_name')->nullable();
            $t->string('payer_email')->nullable();
            $t->string('payer_phone', 40)->nullable();
            $t->string('payer_country', 80)->nullable();
            $t->string('purpose')->nullable();
            $t->text('note')->nullable();
            $t->boolean('needs_review')->default(false);
            $t->json('provider_data')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('payment_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 10);                           // request | response | callback
            $t->unsignedSmallInteger('http_status')->nullable();
            $t->json('payload')->nullable();                       // sensitive fields redacted
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('seat_holds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('departure_id')->constrained()->cascadeOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('pax');
            $t->timestamp('expires_at')->index();
            $t->timestamps();
        });

        Schema::create('booking_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('event', 60);
            $t->json('data')->nullable();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['booking_events', 'seat_holds', 'payment_logs', 'payments', 'booking_addons', 'booking_travelers', 'bookings'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
