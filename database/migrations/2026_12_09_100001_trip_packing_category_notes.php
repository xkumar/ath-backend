<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A note for each packing category (a switch and a rich text in the category), kept as {category name: {on, html}}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->json('packing_notes')->nullable()->after('packing_note'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('packing_notes'));
    }
};
