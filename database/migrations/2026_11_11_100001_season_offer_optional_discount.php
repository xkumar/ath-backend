<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A seasonal offer is mostly a banner with a countdown: the discount is optional, and the banner can link anywhere. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('season_offers', function (Blueprint $t) {
            $t->string('discount_type', 10)->nullable()->change();
            $t->unsignedInteger('discount_value')->nullable()->change();
            $t->string('banner_url', 300)->nullable()->after('banner_text');
        });
    }

    public function down(): void
    {
        Schema::table('season_offers', fn (Blueprint $t) => $t->dropColumn('banner_url'));
    }
};
