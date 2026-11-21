<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $val = fn (string $k) => Setting::where('key', $k)->value('value');
        if (! $val('note_general_itinerary') && ! $val('note_lukla_flight')) {
            return;   // a fresh install: the settings seeder writes the notes
        }
        $notes = [];
        foreach ([
            ['general', 'note_general_itinerary', 'Note', 'warn', 'info'],
            ['lukla', 'note_lukla_flight', 'Lukla flight information', 'info', 'plane'],
        ] as [$id, $key, $title, $style, $icon]) {
            $notes[] = ['id' => $id, 'title' => $val($key.'_title') ?: $title, 'style' => $style, 'icon' => $icon, 'full' => false, 'text' => $val($key) ?: ''];
        }
        $notes[] = [
            'id' => 'helicopter-option', 'title' => 'Helicopter Option', 'style' => 'info', 'icon' => 'plane', 'full' => true,
            'text' => '<p>You have the option to book a direct helicopter flight from Kathmandu to Lukla for an extra charge of USD 450 per person. This price is quoted on a 5-people sharing basis. This is the best alternative to avoid the long drive to Manthali airport during peak season (March, April, May, October, and November).</p>',
        ];
        Setting::updateOrCreate(['key' => 'site_notes'], ['value' => $notes]);
        Setting::whereIn('key', ['note_general_itinerary', 'note_general_itinerary_title', 'note_lukla_flight', 'note_lukla_flight_title'])->delete();
    }

    public function down(): void
    {
    }
};
