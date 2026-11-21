<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->foreignId('destination_id')->constrained();
            $t->foreignId('activity_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('difficulty_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('duration_days');
            $t->unsignedInteger('max_altitude_m')->nullable();
            $t->string('best_season')->nullable();
            $t->string('accommodation')->nullable();
            $t->string('meals')->nullable();
            $t->string('start_place')->nullable();
            $t->string('end_place')->nullable();
            $t->text('summary')->nullable();
            $t->longText('overview')->nullable();
            $t->json('highlights')->nullable();
            $t->json('facts')->nullable();                        // extra facts, no migration needed
            $t->string('booking_provider', 20)->default('wetravel')->index(); // wetravel | hbl
            $t->string('wetravel_ref')->nullable();
            $t->decimal('deposit_percent', 5, 2)->nullable();     // overrides destination
            $t->boolean('allow_private')->default(true);
            $t->unsignedTinyInteger('private_min_pax')->default(2);
            $t->boolean('is_travelers_choice')->default(false);
            $t->json('seo')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('published_at')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('region_trip', function (Blueprint $t) {
            $t->foreignId('region_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->primary(['region_id', 'trip_id']);
        });

        Schema::create('trip_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('media_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20)->default('gallery');           // hero | gallery | map | altitude
            $t->string('caption')->nullable();
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('itinerary_days', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('day_no');
            $t->string('title');
            $t->longText('body')->nullable();
            $t->unsignedInteger('altitude_m')->nullable();
            $t->string('distance')->nullable();
            $t->string('duration')->nullable();
            $t->string('accommodation')->nullable();
            $t->string('meals')->nullable();
            $t->json('media_ids')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->index(['trip_id', 'day_no']);
        });

        Schema::create('trip_inclusions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 10);                               // included | excluded
            $t->string('text', 500);
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('trip_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->longText('body')->nullable();
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('packing_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->string('category', 80);
            $t->string('text');
            $t->string('icon', 40)->nullable();
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('faq_groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('faqs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('faq_group_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete(); // null = global
            $t->string('question', 500);
            $t->longText('answer');
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('related_trips', function (Blueprint $t) {
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('related_trip_id')->constrained('trips')->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->primary(['trip_id', 'related_trip_id']);
        });
    }

    public function down(): void
    {
        foreach (['related_trips', 'faqs', 'faq_groups', 'packing_items', 'trip_notices', 'trip_inclusions', 'itinerary_days', 'trip_media', 'region_trip', 'trips'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
