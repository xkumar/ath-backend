<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addons', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->text('description')->nullable();
            $t->unsignedInteger('price_cents');
            $t->char('currency', 3)->default('USD');
            $t->string('pricing_unit', 20)->default('per_person'); // per_person | per_booking | per_day
            $t->boolean('is_required')->default(false);
            $t->unsignedSmallInteger('max_qty')->nullable();
            $t->boolean('applies_to_all_trips')->default(true);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('addon_trip', function (Blueprint $t) {
            $t->foreignId('addon_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->primary(['addon_id', 'trip_id']);
        });

        Schema::create('promo_codes', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('type', 10);                                // percent | fixed
            $t->unsignedInteger('value');                          // percent, or cents when fixed
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('max_uses_per_customer')->nullable();
            $t->unsignedInteger('min_spend_cents')->nullable();
            $t->unsignedSmallInteger('min_pax')->nullable();
            $t->json('scope')->nullable();                         // trip / destination / activity ids
            $t->unsignedInteger('used_count')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('season_offers', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('description')->nullable();
            $t->string('discount_type', 10);                       // percent | fixed
            $t->unsignedInteger('discount_value');
            $t->json('scope')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');                              // countdown deadline
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        foreach (['season_offers', 'promo_codes', 'addon_trip', 'addons'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
