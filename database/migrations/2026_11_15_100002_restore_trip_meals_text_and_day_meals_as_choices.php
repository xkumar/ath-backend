<?php

use App\Support\Meals;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // 1. the Meals line of a trip is a text field again ("Included"); the earlier change to tick boxes was meant for the itinerary days
    // 2. the meals of an itinerary day are chosen from a list (Breakfast, Lunch, Dinner, Farewell Dinner)
    public function up(): void
    {
        if (! Schema::hasColumn('trips', 'meals')) {
            Schema::table('trips', fn (Blueprint $t) => $t->string('meals')->nullable()->after('accommodation_tip'));
            foreach (DB::table('trips')->select('id', 'meal_options')->get() as $trip) {
                $keys = json_decode((string) $trip->meal_options, true) ?: [];
                $text = $keys === ['breakfast', 'lunch', 'dinner'] ? 'Included' : Meals::format($keys);
                DB::table('trips')->where('id', $trip->id)->update(['meals' => $text]);
            }
            Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('meal_options'));
        }

        Schema::table('itinerary_days', fn (Blueprint $t) => $t->json('meal_options')->nullable()->after('accommodation'));
        foreach (DB::table('itinerary_days')->select('id', 'meals')->get() as $day) {
            // a day with nothing typed stays unset (hidden on the page)
            DB::table('itinerary_days')->where('id', $day->id)->update(['meal_options' => filled($day->meals) ? json_encode(Meals::parse($day->meals)) : null]);
        }
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('meals'));
    }

    public function down(): void
    {
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->string('meals')->nullable()->after('accommodation'));
        foreach (DB::table('itinerary_days')->select('id', 'meal_options')->get() as $day) {
            DB::table('itinerary_days')->where('id', $day->id)->update(['meals' => Meals::format(json_decode((string) $day->meal_options, true))]);
        }
        Schema::table('itinerary_days', fn (Blueprint $t) => $t->dropColumn('meal_options'));
    }
};
