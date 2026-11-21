<?php

use App\Models\Trip;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The "Why book ... with Nepal's leading trekking agency?" section of a trip (docs/mockups/trip.html, after the "Need help booking" card of the
 * Departures section): a title, the reasons (each one rich text) and a highlighted closing text, written in the "Why book" tab of the trip editor.
 * Everest Base Camp Trek gets the text of the mockup. A trip with nothing in the tab shows no such section.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->string('why_title', 200)->nullable();
            $t->json('why_points')->nullable();
            $t->text('why_note')->nullable();
        });

        // the two new drawings for the admin's icon table (the file icons.json is built from the svg files)
        $all = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (['ui-tick-soft', 'ui-shield-check'] as $name) {
            if ($icon = $all[$name] ?? null) {
                DB::table('icons')->insertOrIgnore(['set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'], 'is_builtin' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        \App\Support\IconRegistry::forget();

        if ($trip = Trip::where('slug', 'everest-base-camp-trek')->first()) {
            $trip->update([
                'why_title' => 'Why book the Everest Base Camp Trek with Nepal’s leading trekking agency?',
                'why_points' => array_map(fn ($t) => ['text' => '<p>'.$t.'</p>'], [
                    'Locally owned since 2006, founded by Prem K. Khatry, a former mountain guide, and run from our own office in Thamel, Kathmandu.',
                    'Tripadvisor Travelers’ Choice, Best of the Best winner in 2022, 2024, 2025 and 2026, with reviews on Google, Trustpilot and Exped too.',
                    'Experienced, licensed Nepali guides and porters who know the Khumbu trails, trained in wilderness first aid and paid fairly.',
                    'Safety built into the plan, with acclimatisation days in the itinerary and guides who watch for altitude sickness and know the quickest way down.',
                    'Honest pricing: the price per person is shown up front, with what is included and what is not listed in full. Best price guaranteed.',
                    'Book with confidence, with lifetime deposit protection, a price lock guarantee and 24/7 support from our team.',
                    'Flexible to your plans, with private departures on your own dates, extra days and special requests, or fixed group departures if you prefer.',
                    'Responsible travel: Travelife certified, with fair work for our staff, filtered water instead of plastic bottles, and support for schools and clinics.',
                ]),
                'why_note' => '<p>Your 14-day Everest Base Camp Trek with Ace the Himalaya means travelling with a locally owned, award-winning company that has led Himalayan trips since 2006: honest pricing, experienced local guides and a team in Kathmandu that looks after every detail, so you can focus on the mountains.</p>',
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn(['why_title', 'why_points', 'why_note']));
    }
};
