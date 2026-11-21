<?php

use App\Support\Meals;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // the meals of a trip are chosen from a list (Breakfast, Lunch, Dinner, Farewell Dinner) instead of typed
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->json('meal_options')->nullable()->after('accommodation_tip'));
        foreach (DB::table('trips')->select('id', 'meals')->get() as $trip) {
            DB::table('trips')->where('id', $trip->id)->update(['meal_options' => json_encode(Meals::parse($trip->meals))]);
        }
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('meals'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->string('meals')->nullable()->after('accommodation_tip'));
        foreach (DB::table('trips')->select('id', 'meal_options')->get() as $trip) {
            DB::table('trips')->where('id', $trip->id)->update(['meals' => Meals::format(json_decode((string) $trip->meal_options, true))]);
        }
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('meal_options'));
    }
};
