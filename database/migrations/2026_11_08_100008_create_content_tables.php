<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('country', 80)->nullable();
            $t->unsignedTinyInteger('rating');
            $t->string('title')->nullable();
            $t->text('body');
            $t->date('reviewed_at')->nullable();
            $t->string('source', 30)->default('direct')->index();  // tripadvisor | google | trustpilot | direct
            $t->foreignId('photo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->boolean('is_featured')->default(false);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('review_trip', function (Blueprint $t) {
            $t->foreignId('review_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->primary(['review_id', 'trip_id']);
        });

        Schema::create('video_reviews', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('youtube_url', 500);
            $t->foreignId('thumbnail_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('post_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('team_members', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('role')->nullable();
            $t->longText('bio')->nullable();
            $t->foreignId('photo_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->json('seo')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('posts', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('slug')->unique();
            $t->foreignId('post_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('author_id')->nullable()->constrained('team_members')->nullOnDelete();
            $t->foreignId('featured_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->text('excerpt')->nullable();
            $t->longText('body')->nullable();
            $t->json('seo')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('published_at')->nullable()->index();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('post_trip', function (Blueprint $t) {
            $t->foreignId('post_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->primary(['post_id', 'trip_id']);
        });

        // Trust and company lists share one structure; "kind" separates them.
        Schema::create('trust_items', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 30)->index();                       // award | affiliation | legal_document | fleet | representative | badge
            $t->string('name');
            $t->text('description')->nullable();
            $t->foreignId('media_id')->nullable()->constrained()->nullOnDelete();
            $t->string('link', 500)->nullable();
            $t->json('data')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('comparison_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('heading');
            $t->text('intro')->nullable();
            $t->timestamps();
        });

        Schema::create('comparison_features', function (Blueprint $t) {
            $t->id();
            $t->foreignId('comparison_block_id')->constrained()->cascadeOnDelete();
            $t->string('label');
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('comparison_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('comparison_block_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained();
            $t->string('label');
            $t->string('best_for')->nullable();
            $t->string('badge')->nullable();
            $t->unsignedInteger('sort')->default(0);
        });

        Schema::create('comparison_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('comparison_option_id')->constrained()->cascadeOnDelete();
            $t->foreignId('comparison_feature_id')->constrained()->cascadeOnDelete();
            $t->boolean('included')->default(false);
            $t->string('text')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['trust_items', 'post_trip', 'posts', 'team_members', 'post_categories', 'video_reviews', 'review_trip', 'reviews'] as $n) {
            Schema::dropIfExists($n);
        }
    }
};
