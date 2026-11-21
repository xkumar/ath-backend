<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The "Guaranteed" departure status (a filled tick) and the zoom icon: add the two new drawings to the icon table of the admin. */
return new class extends Migration
{
    public function up(): void
    {
        $all = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (['status-guaranteed', 'ui-zoom'] as $name) {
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
        DB::table('icons')->where(fn ($q) => $q->where('set', 'status')->where('name', 'guaranteed'))->orWhere(fn ($q) => $q->where('set', 'ui')->where('name', 'zoom'))->delete();
    }
};
