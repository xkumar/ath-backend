<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // the icons of the site, managed in the admin (Website > Icons). The built-in ones are copied in from resources/icons.json.
    public function up(): void
    {
        Schema::create('icons', function (Blueprint $t) {
            $t->id();
            $t->string('set', 40);                      // trip | day | activity | ...
            $t->string('name', 60);                     // altitude  (the page asks for "<set>-<name>")
            $t->string('label', 120);
            $t->string('view_box', 40)->default('0 0 24 24');
            $t->text('body');                           // the markup inside <svg>, cleaned
            $t->boolean('is_builtin')->default(false);  // came with the site: can be reset to the original
            $t->timestamps();
            $t->unique(['set', 'name']);
        });

        if (is_file($path = resource_path('icons.json'))) {
            foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
                \Illuminate\Support\Facades\DB::table('icons')->insertOrIgnore([
                    'set' => $icon['set'], 'name' => substr($name, strlen($icon['set']) + 1), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                    'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('icons');
    }
};
