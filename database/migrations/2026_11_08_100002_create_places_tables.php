<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destinations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('intro')->nullable();
            $t->foreignId('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->decimal('deposit_percent', 5, 2)->default(20);   // Nepal 20, Bhutan/Tibet 30
            $t->json('seo')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('slug')->unique();                         // e.g. trekking-in-nepal
            $t->text('intro')->nullable();
            $t->longText('body')->nullable();
            $t->foreignId('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->json('seo')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('regions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('intro')->nullable();
            $t->foreignId('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->json('seo')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('difficulties', function (Blueprint $t) {  // editable list
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->text('description')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['difficulties', 'regions', 'activities', 'destinations'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
