<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The packing-list illustrations and the Tripadvisor, Google and Trustpilot marks are icons (inline svg) like every other icon of the trip page, no longer image files. */
return new class extends Migration
{
    public function up(): void
    {
        if (! is_file($path = resource_path('icons.json'))) {
            return;
        }
        foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
            $inSet = ($icon['set'] === 'pack') || ($icon['set'] === 'brand' && in_array($name, ['brand-tripadvisor', 'brand-google', 'brand-trustpilot'], true));
            if (! $inSet) {
                continue;
            }
            $key = ['set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1)];
            $row = ['label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'], 'is_builtin' => true, 'updated_at' => now()];
            if (DB::table('icons')->where($key)->exists()) {
                DB::table('icons')->where($key)->where('is_builtin', true)->update($row);
            } else {
                DB::table('icons')->insert($key + $row + ['created_at' => now()]);
            }
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'pack')->where('name', 'equipment-general')->delete();
        DB::table('icons')->where('set', 'brand')->whereIn('name', ['tripadvisor', 'google', 'trustpilot'])->delete();
    }
};
