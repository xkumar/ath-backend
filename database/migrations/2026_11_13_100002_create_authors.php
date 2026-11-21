<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // blog authors have their own list (Website > Authors) instead of borrowing the team members
    public function up(): void
    {
        Schema::create('authors', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('role')->nullable();
            $t->text('bio')->nullable();
            $t->unsignedBigInteger('photo_media_id')->nullable()->index();   // a Curator media id
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        // posts that already point at a team member keep their author: the person is copied over
        $map = [];
        foreach (DB::table('posts')->whereNotNull('author_id')->distinct()->pluck('author_id') as $teamId) {
            if ($m = DB::table('team_members')->find($teamId)) {
                $map[$teamId] = DB::table('authors')->insertGetId(['name' => $m->name, 'slug' => $m->slug, 'role' => $m->role, 'bio' => $m->short_bio ?? null, 'photo_media_id' => $m->photo_media_id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        Schema::table('posts', fn (Blueprint $t) => $t->dropForeign(['author_id']));
        foreach ($map as $old => $new) {
            DB::table('posts')->where('author_id', $old)->update(['author_id' => $new]);
        }
        DB::table('posts')->whereNotIn('author_id', array_values($map) ?: [0])->update(['author_id' => null]);
        Schema::table('posts', fn (Blueprint $t) => $t->foreign('author_id')->references('id')->on('authors')->nullOnDelete());
        Schema::table('team_members', fn (Blueprint $t) => $t->dropColumn('short_bio'));
    }

    public function down(): void
    {
        Schema::table('team_members', fn (Blueprint $t) => $t->text('short_bio')->nullable()->after('role'));
        Schema::table('posts', fn (Blueprint $t) => $t->dropForeign(['author_id']));
        DB::table('posts')->update(['author_id' => null]);
        Schema::table('posts', fn (Blueprint $t) => $t->foreign('author_id')->references('id')->on('team_members')->nullOnDelete());
        Schema::dropIfExists('authors');
    }
};
