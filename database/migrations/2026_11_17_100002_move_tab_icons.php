<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // the "Find your next adventure" tab icons get their own group (tabs) so they are easy to find in Website > Icons
    public function up(): void
    {
        DB::table('icons')->where('set', 'ui')->whereIn('name', ['star-outline', 'gem', 'summit', 'timer', 'temple'])->delete();
        foreach ((array) json_decode((string) file_get_contents(resource_path('icons.json')), true) as $name => $icon) {
            DB::table('icons')->insertOrIgnore([
                'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        \App\Support\IconRegistry::forget();
    }

    public function down(): void {}
};
