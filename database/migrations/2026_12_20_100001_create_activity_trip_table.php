<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A trip keeps its one main activity (trips.activity_id) and can also be shown on the pages of other activities. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_trip', function (Blueprint $t) {
            $t->foreignId('activity_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->primary(['activity_id', 'trip_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_trip');
    }
};
