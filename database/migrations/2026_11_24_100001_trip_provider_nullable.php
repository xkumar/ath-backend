<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->string('booking_provider', 20)->nullable()->default('wetravel')->change());
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->string('booking_provider', 20)->default('wetravel')->change());
    }
};
