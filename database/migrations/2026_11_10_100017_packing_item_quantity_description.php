<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('packing_items', function (Blueprint $t) {
            $t->string('quantity', 40)->nullable();      // "1", "1 pair", "1 set", "2 rolls"
            $t->text('description')->nullable();         // short, rich text, one line
        });

        // the categories you pick from in the packing list (edited in Site settings)
        DB::table('settings')->updateOrInsert(
            ['key' => 'packing_categories'],
            ['value' => json_encode(['General', 'Upper Body', 'Torso', 'Lower Body', 'Hands', 'Feet', 'Undergarments', 'First aid kits and medications', 'Other Essentials', 'Optional']), 'created_at' => now(), 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        Schema::table('packing_items', fn (Blueprint $t) => $t->dropColumn(['quantity', 'description']));
    }
};
