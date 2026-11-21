<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Departure;
use App\Models\Destination;
use App\Models\PriceTier;
use App\Models\Trip;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Placeholder trips, prices and one departure per day from 1 Nov 2026 to 31 Dec 2030. Local and staging only. */
class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        $trips = [
            ['Everest Base Camp Trek', 'trekking-in-nepal', 14, 'moderate', 5364, 1500, true],
            ['Annapurna Base Camp Trek', 'trekking-in-nepal', 12, 'moderate', 4130, 1250, false],
            ['Manaslu Circuit Trek', 'trekking-in-nepal', 16, 'challenging', 5160, 1900, false],
            ['Langtang Valley Trek', 'trekking-in-nepal', 9, 'moderate', 3870, 950, false],
            ['Druk Path Trek', 'trekking-in-bhutan', 6, 'moderate', 4200, 1700, false],
        ];

        foreach ($trips as [$title, $activitySlug, $days, $level, $alt, $price, $daily]) {
            $activity = Activity::where('slug', $activitySlug)->firstOrFail();
            $trip = Trip::updateOrCreate(['slug' => \Str::slug($title)], [
                'title' => $title,
                'destination_id' => $activity->destination_id,
                'activity_id' => $activity->id,
                'difficulty_name' => ucfirst($level),
                'difficulty_level' => ['easy' => 1, 'moderate' => 2, 'challenging' => 3, 'strenuous' => 4, 'extreme' => 5][$level] ?? 2,
                'duration_days' => $days,
                'max_altitude_m' => $alt,
                'booking_provider' => $daily ? 'hbl' : 'wetravel',
                'wetravel_ref' => $daily ? null : '66225435',
                'status' => 'published',
                'published_at' => now(),
            ]);

            if ($trip->priceTiers()->doesntExist()) {
                foreach ([[1, 1, 1.35], [2, 2, 1.15], [3, 5, 1.0], [6, null, 0.92]] as [$min, $max, $f]) {
                    PriceTier::create(['trip_id' => $trip->id, 'min_pax' => $min, 'max_pax' => $max, 'price_cents' => (int) round($price * $f) * 100]);
                }
            }

            if ($daily && $trip->departures()->doesntExist()) {
                $this->dailyDepartures($trip, Carbon::parse('2026-11-01'), Carbon::parse('2030-12-31'));
            }
        }
    }

    private function dailyDepartures(Trip $trip, Carbon $from, Carbon $to): void
    {
        $statuses = [['available', 0], ['limited', 9], ['selling_fast', 3], ['available', 0], ['sold_out', 12]];
        $rows = [];
        $n = 0;
        for ($d = $from->copy(); $d->lte($to); $d->addDay(), $n++) {
            [$status, $booked] = $statuses[$n % count($statuses)];
            $rows[] = [
                'trip_id' => $trip->id,
                'start_date' => $d->toDateString(),
                'end_date' => $d->copy()->addDays($trip->duration_days - 1)->toDateString(),
                'capacity' => 12,
                'seats_booked' => $booked,
                'status' => $status,
                'kind' => 'group',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            Departure::insert($chunk);
        }
    }
}
