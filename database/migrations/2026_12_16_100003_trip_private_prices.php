<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Departures > Private trip: a price of its own for private dates, as one price or by group size. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->boolean('private_group_pricing')->default(false);
            $t->unsignedInteger('private_price_cents')->nullable();
            $t->json('private_price_tiers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['private_group_pricing', 'private_price_cents', 'private_price_tiers']));
    }
};
