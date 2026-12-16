<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Departures > Private trip > "Show dates": the trip page offers the chosen private dates to book online. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->boolean('private_show_dates')->default(false));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('private_show_dates'));
    }
};
