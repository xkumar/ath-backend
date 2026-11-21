<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Team members get a full profile (categories, chips, intro, more info, quote, gallery, certificates) and the /team/ page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->renameColumn('role', 'designation');
        });
        Schema::table('team_members', function (Blueprint $t) {
            $t->dropColumn('bio');
            $t->json('categories')->nullable()->after('designation');
            $t->json('chips')->nullable();
            $t->longText('intro')->nullable();
            $t->longText('more_info')->nullable();
            $t->text('quote')->nullable();
            $t->longText('gallery_intro')->nullable();
            $t->json('gallery')->nullable();
            $t->json('certificates')->nullable();
        });

        // the chip icons
        if (is_file($path = resource_path('icons.json'))) {
            foreach ((array) json_decode((string) file_get_contents($path), true) as $name => $icon) {
                if ($icon['set'] !== 'chip') {
                    continue;
                }
                DB::table('icons')->insertOrIgnore([
                    'set' => 'chip', 'name' => substr($name, 5), 'label' => $icon['label'], 'view_box' => $icon['viewBox'], 'body' => $icon['body'],
                    'is_builtin' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            \App\Support\IconRegistry::forget();
        }

        Page::firstOrCreate(['slug' => 'team'], [
            'title' => 'Meet our team',
            'template' => 'team',
            'status' => 'published',
            'seo' => ['title' => 'Meet our team | Ace the Himalaya', 'description' => 'The guides, cooks, office team and representatives of Ace the Himalaya: the people who plan and lead your trip in Nepal, Bhutan and Tibet.'],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'team')->forceDelete();
        DB::table('icons')->where('set', 'chip')->delete();
        Schema::table('team_members', function (Blueprint $t) {
            $t->dropColumn(['categories', 'chips', 'intro', 'more_info', 'quote', 'gallery_intro', 'gallery', 'certificates']);
            $t->longText('bio')->nullable();
        });
        Schema::table('team_members', function (Blueprint $t) {
            $t->renameColumn('designation', 'role');
        });
    }
};
