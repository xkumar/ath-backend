<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The deposit percentage lives on the destination only; a trip no longer has its own copy. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('deposit_percent'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->decimal('deposit_percent', 5, 2)->nullable()->after('booking_provider'));
    }
};
