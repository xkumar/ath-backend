<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The "Trust stats bar" section was a leftover: the trust bar lives inside the hero and the home page never read this one. */
return new class extends Migration {
    public function up(): void
    {
        DB::table('homepage_sections')->where('type', 'trust_stats')->delete();
    }

    public function down(): void
    {
        // not restored: nothing used it
    }
};
