<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // the fewest travelers a booking of this trip's departures can be made for
        Schema::table('trips', fn (Blueprint $t) => $t->unsignedTinyInteger('min_participants')->default(1)->after('booking_deadline_days'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('min_participants'));
    }
};
