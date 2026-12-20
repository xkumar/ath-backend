<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // icons added since the last registry copy (hero-deposit-protection, ui-more)
    public function up(): void
    {
        if (! is_file($path = resource_path('icons.json'))) {
            return;
        }
        foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
            DB::table('icons')->insertOrIgnore([
                'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void
    {
        DB::table('icons')->where(['set' => 'hero', 'name' => 'deposit-protection'])->delete();
        DB::table('icons')->where(['set' => 'ui', 'name' => 'more'])->delete();
    }
};
