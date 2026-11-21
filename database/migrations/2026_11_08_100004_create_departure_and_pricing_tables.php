<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->date('start_date');
            $t->date('end_date');
            $t->unsignedSmallInteger('capacity')->default(12);
            $t->unsignedSmallInteger('seats_booked')->default(0);
            $t->string('status', 20)->default('open');             // open | limited | guaranteed | full | closed | cancelled
            $t->string('kind', 10)->default('group');              // group | private
            $t->unsignedInteger('price_override_cents')->nullable();
            $t->string('provider_override', 20)->nullable();       // null = use the trip's provider
            $t->string('wetravel_departure_ref')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['trip_id', 'start_date']);
            $t->index(['start_date', 'status']);
        });

        Schema::create('price_tiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('departure_id')->nullable()->constrained()->cascadeOnDelete(); // null = trip default
            $t->unsignedSmallInteger('min_pax');
            $t->unsignedSmallInteger('max_pax')->nullable();
            $t->unsignedInteger('price_cents');
            $t->char('currency', 3)->default('USD');
            $t->index(['trip_id', 'departure_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_tiers');
        Schema::dropIfExists('departures');
    }
};
