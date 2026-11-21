<?php

use App\Support\IconRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The climbing icon is an ice axe and the motorcycling icon is a motorcycle with its rider (they replace the first drawings). */
return new class extends Migration
{
    public function up(): void
    {
        $all = (array) json_decode((string) file_get_contents(resource_path('icons.json')), true);
        foreach (['pack-climbing' => 'climbing', 'pack-motorcycling' => 'motorcycling'] as $key => $name) {
            if ($icon = $all[$key] ?? null) {
                DB::table('icons')->where('set', 'pack')->where('name', $name)->update(['label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'], 'updated_at' => now()]);
            }
        }
        IconRegistry::forget();
    }

    public function down(): void
    {
    }
};
