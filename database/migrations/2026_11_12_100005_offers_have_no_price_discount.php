<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// offers no longer take a discount off trip prices (the admin field is gone); promo codes carry the discounts
return new class extends Migration
{
    public function up(): void
    {
        DB::table('season_offers')->update(['discount_type' => null, 'discount_value' => null]);
    }

    public function down(): void {}
};
