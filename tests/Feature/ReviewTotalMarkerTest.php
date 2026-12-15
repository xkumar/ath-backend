<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** {total-reviews} works in the texts of every page of the website, not only the reviews page. */
class ReviewTotalMarkerTest extends TestCase
{
    use RefreshDatabase;

    private function counts(array $c): void
    {
        foreach ($c as $k => $n) {
            Setting::updateOrCreate(['key' => "{$k}_review_count"], ['value' => $n]);
        }
    }

    public function test_the_marker_becomes_the_total_rounded_down_on_pages_the_home_page_trips_and_posts(): void
    {
        $this->counts(['tripadvisor' => 3747, 'google' => 869, 'trustpilot' => 161, 'exped' => 50]);   // 4,827

        $about = Page::where('slug', 'about-us')->first();
        $about->update(['sections' => ['intro' => 'Loved by more than {total-reviews} travellers.']]);
        $this->assertStringContainsString('Loved by more than 4,800 travellers.', $this->get('/api/pages/about-us')->assertOk()->getContent());

        $dest = \App\Models\Destination::create(['name' => 'Nepal', 'slug' => 'nepal', 'is_active' => true]);
        $trip = Trip::create(['title' => 'Test Trek', 'slug' => 'test-trek', 'destination_id' => $dest->id, 'duration_days' => 5, 'status' => 'published', 'summary' => 'Chosen by {total-reviews} reviews.', 'overview' => '<p>Rated by {total-reviews} guests.</p>']);
        $json = $this->getJson('/api/trips/'.$trip->slug)->assertOk()->json('data');
        $this->assertSame('Chosen by 4,800 reviews.', $json['lead']);
        $this->assertStringContainsString('Rated by 4,800 guests.', json_encode($json['overview']));

        $post = Post::create(['title' => 'A post', 'slug' => 'a-post', 'status' => 'published', 'published_at' => now()->subDay(), 'body' => '<p>Over {total-reviews} reviews say so.</p>']);
        $this->assertStringContainsString('Over 4,800 reviews say so.', $this->get('/api/posts/'.$post->slug)->assertOk()->getContent());

        HomepageSection::updateOrCreate(['type' => 'community'], ['data' => ['heading' => 'By {total-reviews} travellers', 'intro_html' => '<p>x</p>']]);
        $this->assertStringNotContainsString('{total-reviews}', $this->get('/api/home')->assertOk()->getContent());
    }

    public function test_with_no_review_counts_more_than_the_marker_is_left_out(): void
    {
        Page::where('slug', 'about-us')->first()->update(['sections' => ['intro' => 'Loved by more than {total-reviews} travellers.']]);
        $body = $this->get('/api/pages/about-us')->assertOk()->getContent();

        $this->assertStringNotContainsString('{total-reviews}', $body);
        $this->assertStringContainsString('Loved by travellers.', $body);
    }
}
