<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** More "Why choose Ace" illustrations (Book with Confidence) and refined drawings for four existing ones. Built-in icons are kept in step with the files. */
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
            $key = ['set' => 'why', 'name' => substr($name, 4)];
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
        DB::table('icons')->where('set', 'why')->whereIn('name', ['price-lock', 'deposit', 'coins', 'reschedule', 'hold', 'booking', 'support'])->delete();
    }
};
