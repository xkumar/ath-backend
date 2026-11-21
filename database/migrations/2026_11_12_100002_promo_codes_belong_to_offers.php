<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $t) {
            $t->unsignedBigInteger('season_offer_id')->nullable()->after('code')->index();   // codes are created inside an offer
        });
        // codes that existed before are filed under the first offer so they stay editable
        if ($offer = DB::table('season_offers')->orderBy('id')->first()) {
            DB::table('promo_codes')->whereNull('season_offer_id')->update(['season_offer_id' => $offer->id]);
        }
        // a fixed code is now whole dollars (it was read as cents, so USD 100 took off USD 1)
    }

    public function down(): void
    {
        Schema::table('promo_codes', fn (Blueprint $t) => $t->dropColumn('season_offer_id'));
    }
};
