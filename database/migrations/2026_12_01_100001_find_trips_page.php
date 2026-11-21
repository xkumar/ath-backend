<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;

/** The /find-trips/ page (template "Find trips", designed in docs/mockups/find-trips.html). */
return new class extends Migration
{
    public function up(): void
    {
        Page::firstOrCreate(['slug' => 'find-trips'], [
            'title' => 'Find trips',
            'template' => 'find-trips',
            'status' => 'published',
            'seo' => ['title' => 'Find Trips: Treks, Tours and Climbs in Nepal, Bhutan and Tibet | Ace the Himalaya', 'description' => 'Find a trek, tour or climb in Nepal, Bhutan or Tibet. Filter by destination, activity, region, trip length, difficulty, price and travel month.'],
            'sections' => [
                'heading' => 'Find your trip',
                'lead' => 'Treks, tours and climbs in Nepal, Bhutan and Tibet. Narrow the list by where, how long, how hard and when.',
                'shortcuts' => [
                    ['label' => 'Treks in Nepal', 'destination' => 'Nepal', 'activity' => 'Trekking in Nepal'],
                    ['label' => 'Short trips', 'days' => '1-7'],
                    ['label' => 'Bhutan', 'destination' => 'Bhutan'],
                    ['label' => 'Group departures', 'type' => 'group'],
                ],
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'find-trips')->forceDelete();
    }
};
