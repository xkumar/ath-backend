<?php

namespace Tests\Feature;

use App\Filament\Resources\Reviews\Pages\ManageReviews;
use App\Filament\Resources\VideoReviews\Pages\ManageVideoReviews;
use App\Models\Review;
use App\Models\User;
use App\Models\VideoReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewListOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_the_reviews_list_shows_the_latest_review_first(): void
    {
        $review = fn (string $name, ?string $date) => Review::create(['name' => $name, 'body' => 'Good.', 'rating' => 5, 'source' => 'direct', 'reviewed_at' => $date]);
        $old = $review('Old', '2024-03-01');
        $undated = $review('Undated', null);
        $new = $review('New', '2026-10-01');

        Livewire::test(ManageReviews::class)->assertCanSeeTableRecords([$new, $old, $undated], inOrder: true);
    }

    public function test_the_video_reviews_list_shows_the_latest_video_first(): void
    {
        $video = function (string $title, int $sort, int $daysAgo) {
            $v = VideoReview::create(['title' => $title, 'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'sort' => $sort]);
            $v->forceFill(['created_at' => now()->subDays($daysAgo)->startOfDay()])->saveQuietly();

            return $v;
        };
        $second = $video('Imported second', 1, 10);
        $first = $video('Imported first', 0, 10);
        $added = $video('Added later', 5, 1);

        Livewire::test(ManageVideoReviews::class)->assertCanSeeTableRecords([$added, $first, $second], inOrder: true);
    }
}
