<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Tripadvisor bubbles and the heart badge of the trip page heading: add the new drawing to the icon table of the admin. */
return new class extends Migration
{
    public function up(): void
    {
        $all = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (['ui-ta-bubbles', 'ui-heart-badge'] as $name) {
            if ($icon = $all[$name] ?? null) {
                DB::table('icons')->insertOrIgnore([
                    'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                    'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where(fn ($q) => $q->where('set', 'ui')->whereIn('name', ['ta-bubbles', 'heart-badge']))->delete();
    }
};
