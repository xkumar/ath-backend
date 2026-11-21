<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('editor')->after('email')->index(); // admin | editor | sales (checked in code)
        });

        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 30)->default('public');
            $t->string('path');
            $t->string('alt')->nullable();
            $t->string('mime', 100)->nullable();
            $t->unsignedBigInteger('size')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->json('focal_point')->nullable();
            $t->timestamps();
        });

        // One registry for every root-level URL (destinations, activities, pages, posts).
        Schema::create('slugs', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('type', 40);               // destination | activity | page | post
            $t->unsignedBigInteger('target_id');
            $t->timestamps();
            $t->unique(['type', 'target_id']);
        });

        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('from_path')->unique();
            $t->string('to_path', 500);
            $t->unsignedSmallInteger('status_code')->default(301);
            $t->unsignedInteger('hits')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->json('value')->nullable();
            $t->timestamps();
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->string('template', 40)->default('default');
            $t->json('sections')->nullable();
            $t->json('seo')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('menus', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();          // about-us | footer-company | ...
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('menu_items')->nullOnDelete();
            $t->string('group_heading')->nullable();
            $t->string('label');
            $t->string('link_type', 20)->default('url'); // url | page | trip | activity | destination
            $t->string('link_target', 500)->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('homepage_sections', function (Blueprint $t) {
            $t->id();
            $t->string('type', 40);
            $t->json('data')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject_type', 80)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('event', 60);
            $t->json('changes')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['activity_log', 'homepage_sections', 'menu_items', 'menus', 'pages', 'settings', 'redirects', 'slugs', 'media'] as $n) {
            Schema::dropIfExists($n);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
