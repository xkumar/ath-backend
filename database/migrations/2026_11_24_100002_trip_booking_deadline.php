<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // days before the start date after which a departure is no longer listed or bookable (every trip starts at 3)
        Schema::table('trips', fn (Blueprint $t) => $t->unsignedSmallInteger('booking_deadline_days')->default(3)->after('group_max_seats'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('booking_deadline_days'));
    }
};
