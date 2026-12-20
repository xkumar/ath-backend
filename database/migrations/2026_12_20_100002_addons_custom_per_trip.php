<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An add-on with a trip_id belongs to that one trip (written in the trip editor); without one it is a shared add-on of Bookings > Add-ons. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('addons', function (Blueprint $t) {
            $t->foreignId('trip_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('addons', function (Blueprint $t) {
            $t->dropConstrainedForeignId('trip_id');
        });
    }
};
