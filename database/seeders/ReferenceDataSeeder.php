<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Setting;
use App\Models\Slug;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Real reference data from requirements section 2.1 and 7. Safe to run in production. */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        $places = [
            'Nepal' => [20, [
                'trekking-in-nepal', 'climbing-and-expedition-in-nepal', 'cultural-tour-sightseeing-in-nepal', 'mountain-biking-in-nepal',
                'luxury-treks-in-nepal', 'luxury-tours-in-nepal', 'day-trips-in-nepal', 'voluntourism-in-nepal', 'extend-your-trip-in-nepal',
                'other-activities-in-nepal']],
            'Bhutan' => [30, ['trekking-in-bhutan', 'cultural-tour-and-sightseeing-in-bhutan', 'festival-tours-in-bhutan',
                'cycling-and-mountain-biking-in-bhutan', 'motorcycling-in-bhutan']],
            'Tibet' => [30, ['trekking-in-tibet', 'climbing-and-expedition-in-tibet', 'cultural-tour-and-sightseeing-in-tibet',
                'cycling-and-mountain-biking-in-tibet']],
            // Placeholder deposit for multi-country trips: confirm with the client.
            'Multi Country' => [30, ['nepal-and-tibet', 'nepal-and-bhutan', 'nepal-tibet-and-bhutan']],
        ];

        $i = 0;
        foreach ($places as $name => [$deposit, $activities]) {
            $dest = Destination::updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'deposit_percent' => $deposit, 'sort' => $i++]);
            Slug::updateOrCreate(['slug' => $dest->slug], ['type' => 'destination', 'target_id' => $dest->id]);
            foreach ($activities as $j => $slug) {
                $label = Str::of($slug)->replace('-', ' ')->title()->replace([' And ', ' In ', ' Of '], [' and ', ' in ', ' of '])->toString();
                $act = Activity::updateOrCreate(['slug' => $slug], ['destination_id' => $dest->id, 'name' => $label, 'sort' => $j]);
                Slug::updateOrCreate(['slug' => $slug], ['type' => 'activity', 'target_id' => $act->id]);
            }
        }

        // The names offered in the trip editor's "Difficulty name" list (edit them in Site settings).
        Setting::firstOrCreate(['key' => 'difficulty_names'], ['value' => ['Easy', 'Moderate', 'Challenging', 'Strenuous', 'Extreme']]);

        foreach (['processing_fee_percent' => 3.5, 'default_booking_provider' => 'wetravel'] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
