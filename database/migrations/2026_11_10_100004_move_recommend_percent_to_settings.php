<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Setting::where('key', 'tripadvisor_recommend_percent')->exists()) {
            Setting::create(['key' => 'tripadvisor_recommend_percent', 'value' => 99]);
        }
        Schema::table('trips', fn (Blueprint $t) => $t->dropColumn('tripadvisor_recommend_percent'));
    }

    public function down(): void
    {
        Schema::table('trips', fn (Blueprint $t) => $t->unsignedTinyInteger('tripadvisor_recommend_percent')->nullable()->default(99));
    }
};
