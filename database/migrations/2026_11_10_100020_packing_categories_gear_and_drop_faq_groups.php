<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // three more packing categories, placed before "Optional"
        $row = DB::table('settings')->where('key', 'packing_categories')->value('value');
        $list = $row ? (json_decode($row, true) ?: []) : [];
        $add = array_values(array_diff(['Climbing equipment', 'Mountain biking', 'Motorcycling gear'], $list));
        if ($add) {
            $at = array_search('Optional', $list, true);
            array_splice($list, $at === false ? count($list) : $at, 0, $add);
            DB::table('settings')->updateOrInsert(['key' => 'packing_categories'], ['value' => json_encode($list), 'updated_at' => now(), 'created_at' => now()]);
        }

        // FAQ group names are typed freely now: no list to manage
        DB::table('settings')->where('key', 'faq_groups')->delete();
    }

    public function down(): void
    {
    }
};
