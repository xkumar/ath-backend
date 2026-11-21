<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The "Why choose Ace" set gets one illustration for each of the 19 reasons (the Why Ace page). */
return new class extends Migration
{
    public function up(): void
    {
        if (! is_file($path = resource_path('icons.json'))) {
            return;
        }
        foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
            if ($icon['set'] !== 'why') {
                continue;
            }
            DB::table('icons')->insertOrIgnore([
                'set' => 'why', 'name' => substr($name, 4), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'why')->whereIn('name', ['star', 'leaf', 'team', 'card', 'clock', 'drop', 'percent', 'plane', 'thumb', 'umbrella', 'doc', 'ratio', 'globe'])->delete();
    }
};
