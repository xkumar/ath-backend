<?php

use App\Support\BestSeason;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->json('best_months')->nullable()->after('max_altitude_m'));
        foreach (DB::table('trips')->whereNotNull('best_season')->get(['id', 'best_season']) as $row) {
            $months = BestSeason::parse($row->best_season);
            DB::table('trips')->where('id', $row->id)->update(['best_months' => $months ? json_encode($months) : null]);
        }
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('best_season'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->string('best_season')->nullable());
        foreach (DB::table('trips')->whereNotNull('best_months')->get(['id', 'best_months']) as $row) {
            DB::table('trips')->where('id', $row->id)->update(['best_season' => BestSeason::format(json_decode($row->best_months, true))]);
        }
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('best_months'));
    }
};
