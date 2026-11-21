<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The trips a team member leads, in the order chosen in the admin. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->json('led_trip_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->dropColumn('led_trip_ids');
        });
    }
};
