<?php

use App\Models\Trip;
use App\Support\PackingSync;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The revised packing list for the trekking trips (trekking and luxury treks in Nepal, Bhutan treks that have the standard list or none).
 * Categories follow the pasted list: what the site called "Upper Body" (hats, scarf, sunglasses) is now "Head", and what it called "Torso" is now "Upper Body".
 * Climbing, biking, tour and custom lists are left alone. The old list is kept by ContentBackup when it shrinks.
 */
return new class extends Migration {
    /** @return array<int, array{category: string, items: array<int, array{0: string, 1?: string, 2?: string}>}> */
    private function list(): array
    {
        return [
            ['category' => 'General', 'items' => [['Sleeping bag'], ['Sleeping bag liner'], ['Down jacket'], ['Day pack'], ['Duffel bag'], ['Water bottle'], ['Trekking pole'], ['Headlamp'], ['Dry bag'], ['Adapter'], ['Passport']]],
            ['category' => 'Head', 'items' => [['Sunhat or cap'], ['Knitted hat or beanie'], ['Scarf or neck buff'], ['Sunglasses']]],
            ['category' => 'Upper Body', 'items' => [
                ['Thermal base layer', '', 'Lightweight for warmer months and heavyweight for colder months'],
                ['Quick-drying T-shirts', '2'], ['Long-sleeved trekking shirts', '2'],
                ['Fleece jacket or pullover'], ['Waterproof and windproof jacket'],
            ]],
            ['category' => 'Lower Body', 'items' => [
                ['Thermal base layer', '', 'Lightweight for warmer months and heavyweight for colder months'],
                ['Hiking pants', '2'], ['Comfortable pants', '', 'For wearing inside teahouses'],
                ['Waterproof and windproof pants'], ['Hiking shorts'],
            ]],
            ['category' => 'Hands', 'items' => [
                ['Lightweight gloves or liner gloves'],
                ['Warm, wind and waterproof outer gloves', '', 'Insulated gloves recommended for colder months'],
            ]],
            ['category' => 'Feet', 'items' => [
                ['Waterproof hiking or trekking boots'], ['Warm woolen or thermal socks'], ['Regular hiking socks'],
                ['Thin liner socks', '', 'Optional'], ['Comfortable shoes or sneakers', '', 'For wearing around teahouses'],
                ['Gaiters', '', 'Lightweight for dust or heavier ones for snow in colder months (optional)'],
                ['Ice cleats or microspikes', '', 'Recommended from November to March for walking on icy or slippery trails'],
            ]],
            ['category' => 'Undergarments', 'items' => [
                ['Quick-drying underwear', '', 'Laundry facilities are available at some stops during the trek'],
                ['Sports bras', '', 'For women'], ['Comfortable sleeping clothes or pajamas'],
            ]],
            ['category' => 'First aid kits and medications', 'items' => [
                ['Sunscreen'], ['Lip balm'], ['Moisturizing cream or skin ointment'], ['Personal medications'],
                ['Basic personal first aid supplies'], ['Toothbrush and toothpaste'], ['Toilet paper', '2 rolls'],
                ['Soap, shampoo and other personal toiletries'], ['Quick-drying towel'],
            ]],
            ['category' => 'Other Essentials', 'items' => [
                ['Extra passport-sized photos'],
                ['Water purification tablets or UV water purifier', '', 'If you plan to treat drinking water yourself'],
                ['Hydration Bladder'], ['Pillowcase'], ['High-energy snacks', '', 'Such as protein bars, nuts or chocolate'],
                ['Airline tickets', '', 'Please leave a copy at our Kathmandu office in case your flight date changes'],
                ['Earplugs'],
            ]],
            ['category' => 'Optional', 'items' => [
                ['Power bank or spare batteries'], ['Camera and mobile phone'], ['Books, playing cards or travel games'],
                ['Binoculars'], ['Whistle'], ['Thermos flask for keeping water or drinks warm'],
            ]],
        ];
    }

    /** The two renames, in every trip, its notes and the Site settings list: old "Upper Body" -> "Head", then old "Torso" -> "Upper Body". */
    private function renameCategories(): void
    {
        $row = DB::table('settings')->where('key', 'packing_categories')->value('value');
        $list = $row ? (json_decode($row, true) ?: []) : [];
        $names = array_map(fn ($c) => is_array($c) ? ($c['name'] ?? '') : $c, $list);
        if (! in_array('Torso', $names, true)) {
            return;   // already renamed
        }
        foreach ($list as $i => $c) {
            $n = is_array($c) ? ($c['name'] ?? '') : $c;
            $new = $n === 'Upper Body' ? 'Head' : ($n === 'Torso' ? 'Upper Body' : $n);
            $list[$i] = is_array($c) ? ['name' => $new] + $c : $new;
        }
        DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode($list), 'updated_at' => now()]);

        DB::table('packing_items')->where('category', 'Upper Body')->update(['category' => 'Head']);
        DB::table('packing_items')->where('category', 'Torso')->update(['category' => 'Upper Body']);
        foreach (DB::table('trips')->whereNotNull('packing_notes')->get(['id', 'packing_notes']) as $t) {
            $notes = json_decode($t->packing_notes, true) ?: [];
            $out = [];
            foreach ($notes as $k => $v) {
                $out[$k === 'Upper Body' ? 'Head' : ($k === 'Torso' ? 'Upper Body' : $k)] = $v;
            }
            DB::table('trips')->where('id', $t->id)->update(['packing_notes' => json_encode($out)]);
        }
    }

    public function up(): void
    {
        $this->renameCategories();

        $firstAid = '<p>Our guides carry a first aid kit and essential medications during the trek. However, we recommend bringing your own personal supplies.</p>';

        foreach (Trip::withoutGlobalScopes()->whereIn('activity_id', [1, 5, 11])->get() as $trip) {
            $have = $trip->packingItems()->pluck('category')->map(fn ($c) => strtolower($c));
            if ($have->isNotEmpty() && ! $have->contains('head')) {
                continue;   // a custom list (not the standard one): leave it
            }

            // notes written on the old categories stay (matched without regard to capitals)
            $old = collect($trip->packing_notes ?? [])->mapWithKeys(fn ($n, $k) => [strtolower($k) => $n]);

            $groups = collect($this->list())->map(function ($g) use ($old, $firstAid) {
                $n = $old[strtolower($g['category'])] ?? null;
                $isAid = $g['category'] === 'First aid kits and medications';

                return [
                    'category' => $g['category'],
                    'note_on' => $n ? (bool) ($n['on'] ?? false) : $isAid,
                    'note' => $n ? (string) ($n['html'] ?? '') : ($isAid ? $firstAid : ''),
                    'items' => collect($g['items'])->map(fn ($i) => ['text' => $i[0], 'quantity' => ($i[1] ?? '') !== '' ? $i[1] : null, 'description' => $i[2] ?? null])->all(),
                ];
            })->all();

            PackingSync::apply($trip, $groups);
        }
    }

    public function down(): void
    {
    }
};
