<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // the title of the "Other Similar Trips" row; empty = the site's default
        Schema::table('trips', fn (Blueprint $t) => $t->string('related_title')->nullable());
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('related_title'));
    }
};
