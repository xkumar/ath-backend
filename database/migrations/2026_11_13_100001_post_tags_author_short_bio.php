<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->json('tags')->nullable()->after('excerpt'));              // chips above the title
        Schema::table('team_members', fn (Blueprint $t) => $t->text('short_bio')->nullable()->after('role'));    // the box at the end of a blog post
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('tags'));
        Schema::table('team_members', fn (Blueprint $t) => $t->dropColumn('short_bio'));
    }
};
