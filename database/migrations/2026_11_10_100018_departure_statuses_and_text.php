<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('departures', function (Blueprint $t) {
            $t->string('status_text', 120)->nullable()->after('status');   // e.g. "Only 4 spaces left"
            $t->string('status', 20)->default('available')->change();
        });

        // the four statuses shown on the trip page: available, limited, selling_fast, sold_out
        DB::table('departures')->whereIn('status', ['open', 'guaranteed'])->update(['status' => 'available']);
        DB::table('departures')->whereIn('status', ['full', 'closed', 'cancelled'])->update(['status' => 'sold_out']);
    }

    public function down(): void
    {
        DB::table('departures')->where('status', 'available')->update(['status' => 'open']);
        DB::table('departures')->where('status', 'sold_out')->update(['status' => 'full']);
        Schema::table('departures', function (Blueprint $t) {
            $t->string('status', 20)->default('open')->change();
            $t->dropColumn('status_text');
        });
    }
};
