<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Post;
use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use App\Support\FrontendCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FrontendCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.frontend.revalidate_secret' => 'secret', 'services.frontend.url' => 'http://site.test']);
        Http::fake();
        FrontendCache::flush();   // nothing left over from making the test's own data
    }

    /** The tags of the one call sent after $save, having checked that everything else is marked old too. */
    private function sent(\Closure $save): array
    {
        FrontendCache::flush();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake();
        $save();
        FrontendCache::flush();
        $tags = null;
        Http::assertSent(function ($r) use (&$tags) {
            $tags = $r['tags'];

            return $r->url() === 'http://site.test/api/revalidate/' && $r['stale'] === ['content'];
        });
        Http::assertSentCount(1);

        return $tags;
    }

    public function test_saving_a_blog_post_refreshes_the_blog(): void
    {
        $tags = $this->sent(fn () => Post::create(['title' => 'New post', 'slug' => 'new-post', 'body' => '<p>Hi</p>', 'status' => 'draft']));

        $this->assertEmpty(array_diff(['posts', 'categories', 'page-blog', 'sitemap'], $tags));
    }

    public function test_saving_or_deleting_a_review_refreshes_the_trips_it_is_shown_on(): void
    {
        $destination = Destination::create(['name' => 'Nepal', 'slug' => 'nepal']);
        $activity = Activity::create(['name' => 'Trekking', 'slug' => 'trekking', 'destination_id' => $destination->id]);
        $trip = fn (string $slug) => Trip::create(['title' => $slug, 'slug' => $slug, 'destination_id' => $destination->id, 'activity_id' => $activity->id, 'duration_days' => 5, 'status' => 'published']);
        [$read, $watched] = [$trip('read-about'), $trip('watched')];
        $trip('other');

        $tags = $this->sent(function () use ($read, $watched) {
            // the trips are linked after the review is saved, as the admin form does
            Review::create(['name' => 'A', 'body' => 'Good.', 'rating' => 5, 'source' => 'direct'])->trips()->sync([$read->id]);
            VideoReview::create(['title' => 'V', 'youtube_url' => 'https://www.youtube.com/watch?v=abcdefghijk'])->trips()->sync([$watched->id]);
        });

        $this->assertEmpty(array_diff(['home', 'pages', 'team', 'trip-read-about', 'trip-watched'], $tags));
        $this->assertNotContains('trip-other', $tags);
        $this->assertContains('trip-read-about', $this->sent(fn () => Review::firstOrFail()->delete()));
    }

    public function test_a_change_without_a_page_of_its_own_only_marks_the_website_old(): void
    {
        $this->assertSame(['sitemap'], $this->sent(fn () => FrontendCache::content()));
    }

    public function test_nothing_is_sent_when_nothing_was_saved(): void
    {
        FrontendCache::flush();

        Http::assertNothingSent();
    }
}
