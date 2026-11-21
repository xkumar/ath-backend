<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-trip control of the TripAdvisor trust line under the title (reviews count and "Recommended by x%"). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->boolean('show_tripadvisor')->default(true);
            $t->unsignedTinyInteger('tripadvisor_recommend_percent')->nullable()->default(99);   // empty = no "Recommended by" part
        });
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['show_tripadvisor', 'tripadvisor_recommend_percent']));
    }
};
