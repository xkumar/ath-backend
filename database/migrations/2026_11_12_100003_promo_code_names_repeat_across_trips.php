<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // every trip has its own promo codes, so the same code name can exist on several trips with a different discount each
    public function up(): void
    {
        Schema::table('promo_codes', function (Blueprint $t) {
            $t->dropUnique(['code']);
            $t->index('code');
        });
    }

    public function down(): void
    {
        Schema::table('promo_codes', function (Blueprint $t) {
            $t->dropIndex(['code']);
            $t->unique('code');
        });
    }
};
