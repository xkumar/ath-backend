<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // the six icons of the home page section "Community support"
    public function up(): void
    {
        if (! is_file($path = resource_path('icons.json'))) {
            return;
        }
        foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
            if ($icon['set'] !== 'community') {
                continue;
            }
            DB::table('icons')->insertOrIgnore([
                'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where('set', 'community')->delete();
        \App\Support\IconRegistry::forget();
    }
};
