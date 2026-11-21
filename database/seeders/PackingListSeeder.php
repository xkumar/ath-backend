<?php

namespace Database\Seeders;

use App\Models\Trip;
use Illuminate\Database\Seeder;

/** The Everest Base Camp trek packing list from the approved mockup: intro, categories, items, quantities, short descriptions. Safe to run again. */
class PackingListSeeder extends Seeder
{
    public function run(): void
    {
        $trip = Trip::where('slug', 'everest-base-camp-trek')->first();
        if (! $trip) {
            return;
        }
        $data = json_decode(file_get_contents(database_path('seeders/ebc_packing.json')), true);

        $trip->update(['packing_intro' => $data['intro'], 'packing_note' => $data['note'] ?? null]);
        $trip->packingItems()->delete();
        $sort = 0;
        foreach ($data['groups'] as $group) {
            foreach ($group['items'] as $item) {
                $trip->packingItems()->create(['category' => $group['category'], 'text' => $item['text'], 'quantity' => $item['quantity'], 'description' => $item['description'], 'sort' => $sort++]);
            }
        }
    }
}
