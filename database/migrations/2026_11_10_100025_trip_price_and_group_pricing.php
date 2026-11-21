<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Trip Price" is the one price per person. "Group Price" switches to the group size price list instead.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->unsignedInteger('price_cents')->nullable()->after('booking_provider');
            $t->boolean('group_pricing')->default(true)->after('price_cents');   // existing trips keep their group size prices
        });
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['price_cents', 'group_pricing']));
    }
};
