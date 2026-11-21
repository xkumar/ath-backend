<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Show Download PDF" of the trip editor's Extras tab: the Download PDF button under the price card (on for every trip). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->boolean('show_pdf')->default(true));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('show_pdf'));
    }
};
