<?php

use App\Support\IconRegistry;
use App\Support\PackingIcons;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Packing categories get an icon each (Site settings > Packing categories). The categories become {name, icon}, with the icon the trip page
 * matched from the name until now. The one general-equipment picture is added to the Icons screen (it is a picture, loaded as a file).
 */
return new class extends Migration
{
    public function up(): void
    {
        $path = resource_path('icons/pack-equipment-general.svg');
        if (File::exists($path) && ! DB::table('icons')->where('set', 'pack')->where('name', 'equipment-general')->exists()) {
            $svg = File::get($path);
            preg_match('/viewBox="([^"]+)"/', $svg, $vb);
            $body = trim(preg_replace('#^.*?<svg[^>]*>|</svg>\s*$#s', '', $svg));
            DB::table('icons')->insert(['set' => 'pack', 'name' => 'equipment-general', 'label' => 'Packing: general equipment (picture)', 'view_box' => $vb[1] ?? '0 0 43 43', 'body' => $body, 'is_builtin' => true, 'created_at' => now(), 'updated_at' => now()]);
            IconRegistry::forget();
        }

        $row = DB::table('settings')->where('key', 'packing_categories')->first();
        if ($row) {
            $list = (array) json_decode((string) $row->value, true);
            $out = collect($list)->map(fn ($c) => is_array($c) ? $c : ['name' => (string) $c, 'icon' => PackingIcons::guess((string) $c)])->all();
            DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode($out)]);
        }
    }

    public function down(): void
    {
        $row = DB::table('settings')->where('key', 'packing_categories')->first();
        if ($row) {
            DB::table('settings')->where('key', 'packing_categories')->update(['value' => json_encode(collect((array) json_decode((string) $row->value, true))->map(fn ($c) => is_array($c) ? $c['name'] : $c)->values()->all())]);
        }
        DB::table('icons')->where('set', 'pack')->where('name', 'equipment-general')->delete();
        IconRegistry::forget();
    }
};
