<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Difficulty is now a level (1 to 5) plus a name picked from a list in Site settings, so the Difficulties table goes.
 * Also: free-text activity label, and optional tooltips for accommodation and meals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->unsignedTinyInteger('difficulty_level')->nullable();
            $t->string('difficulty_name', 80)->nullable();
            $t->string('activity_label', 120)->nullable();
            $t->string('accommodation_tip', 500)->nullable();
            $t->string('meals_tip', 500)->nullable();
        });

        if (Schema::hasTable('difficulties')) {
            DB::statement('update trips t join difficulties d on d.id = t.difficulty_id set t.difficulty_level = d.level, t.difficulty_name = d.name');
            $names = DB::table('difficulties')->orderBy('level')->orderBy('sort')->pluck('name')->all();
        }
        DB::table('settings')->updateOrInsert(
            ['key' => 'difficulty_names'],
            ['value' => json_encode(! empty($names) ? $names : ['Easy', 'Moderate', 'Challenging', 'Strenuous', 'Extreme']), 'created_at' => now(), 'updated_at' => now()],
        );

        Schema::table('trips', fn (Blueprint $t) => $t->dropConstrainedForeignId('difficulty_id'));
        Schema::dropIfExists('difficulties');
    }

    public function down(): void
    {
        Schema::create('difficulties', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->unsignedTinyInteger('level')->default(1);
            $t->text('description')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::table('trips', function (Blueprint $t) {
            $t->foreignId('difficulty_id')->nullable()->constrained()->nullOnDelete();
            $t->dropColumn(['difficulty_level', 'difficulty_name', 'activity_label', 'accommodation_tip', 'meals_tip']);
        });
    }
};
