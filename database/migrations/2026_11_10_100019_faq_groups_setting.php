<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // the groups you pick from in a trip's FAQs (edited in Site settings)
        DB::table('settings')->updateOrInsert(
            ['key' => 'faq_groups'],
            ['value' => json_encode(['General', 'Weather and Temperature', 'Arrival and Visas', 'Trek Cost', 'Who Can Trek?', 'Physical Fitness', 'Trek Preparation and Packing', 'Accommodation, Food, Water, Toilets & Showers', 'Health and Safety', 'Practical Matters', 'Transportation and Flights']), 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'faq_groups')->delete();
    }
};
