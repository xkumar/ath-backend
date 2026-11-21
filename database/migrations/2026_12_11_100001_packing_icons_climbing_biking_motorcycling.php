<?php

use App\Support\IconRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Own icons for the climbing, mountain biking and motorcycling packing categories (they used the general equipment picture). */
return new class extends Migration
{
    private const NEW = ['pack-climbing' => 'Climbing equipment', 'pack-mountain-biking' => 'Mountain biking', 'pack-motorcycling' => 'Motorcycling gear'];

    public function up(): void
    {
        $all = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (array_keys(self::NEW) as $name) {
            if ($icon = $all[$name] ?? null) {
                DB::table('icons')->insertOrIgnore([
                    'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                    'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        IconRegistry::forget();

        // the categories that were matched to the general picture by their name get their own icon (a choice someone made is left alone)
        $row = DB::table('settings')->where('key', 'packing_categories')->first();
        if ($row) {
            $out = collect((array) json_decode((string) $row->value, true))->map(function ($c) {
                $own = (string) array_search($c['name'] ?? '', self::NEW, true);
                $words = ['pack-climbing' => 'climbing', 'pack-mountain-biking' => 'biking', 'pack-motorcycling' => 'motorcycl'];
                foreach ($words as $icon => $w) {
                    if (is_array($c) && ($c['icon'] ?? null) === 'pack-equipment-general' && str_contains(strtolower((string) $c['name']), $w)) {
                        $c['icon'] = $icon;
                    }
                }

                return $c;
            })->all();
            DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode($out)]);
        }
    }

    public function down(): void
    {
        $row = DB::table('settings')->where('key', 'packing_categories')->first();
        if ($row) {
            $out = collect((array) json_decode((string) $row->value, true))->map(function ($c) {
                if (in_array($c['icon'] ?? null, array_keys(self::NEW), true)) {
                    $c['icon'] = 'pack-equipment-general';
                }

                return $c;
            })->all();
            DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode($out)]);
        }
        DB::table('icons')->where('set', 'pack')->whereIn('name', ['climbing', 'mountain-biking', 'motorcycling'])->delete();
        IconRegistry::forget();
    }
};
