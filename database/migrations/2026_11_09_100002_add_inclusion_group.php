<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_inclusions', fn (Blueprint $t) => $t->string('group_name', 120)->nullable()->after('kind'));
    }

    public function down(): void
    {
        Schema::table('trip_inclusions', fn (Blueprint $t) => $t->dropColumn('group_name'));
    }
};
