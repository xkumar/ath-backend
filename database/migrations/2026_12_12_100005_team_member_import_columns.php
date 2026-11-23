<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_members', function (Blueprint $t) {
            $t->string('imported_from', 500)->nullable();    // the address of the old page the member was imported from
            $t->json('import_report')->nullable();           // what the import found; cleared when the member is marked as reviewed
        });
    }

    public function down(): void
    {
        Schema::table('team_members', fn (Blueprint $t) => $t->dropColumn(['imported_from', 'import_report']));
    }
};
