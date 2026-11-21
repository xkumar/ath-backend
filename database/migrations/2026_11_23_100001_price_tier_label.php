<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // a name shown instead of "1 Pax" / "2 Pax", e.g. "Single occupancy" and "Double occupancy"
        Schema::table('price_tiers', fn (Blueprint $t) => $t->string('label', 60)->nullable()->after('max_pax'));
    }

    public function down(): void
    {
        Schema::table('price_tiers', fn (Blueprint $t) => $t->dropColumn('label'));
    }
};
