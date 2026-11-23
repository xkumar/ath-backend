<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->string('imported_from', 500)->nullable()->after('seo');   // the address of the old page the trip was imported from
            $t->json('import_report')->nullable()->after('imported_from'); // what the import found; cleared when the trip is marked as reviewed
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $t) {
            $t->dropColumn(['imported_from', 'import_report']);
        });
    }
};
