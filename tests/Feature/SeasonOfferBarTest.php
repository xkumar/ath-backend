<?php

namespace Tests\Feature;

use App\Models\SeasonOffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonOfferBarTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_offer_without_a_discount_drives_the_top_bar(): void
    {
        $this->assertNull($this->getJson('/api/site')->json('data.offer'));

        SeasonOffer::create(['title' => 'Spring offer', 'banner_text' => 'Spring offer: free upgrade', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(5), 'is_active' => true]);

        $offer = $this->getJson('/api/site')->assertOk()->json('data.offer');
        $this->assertSame('Spring offer: free upgrade', $offer['text']);
        $this->assertSame('/offers/', $offer['url']);
        $this->assertNotEmpty($offer['ends_at']);
    }

    public function test_an_ended_or_switched_off_offer_is_not_shown(): void
    {
        SeasonOffer::create(['title' => 'Old', 'starts_at' => now()->subDays(9), 'ends_at' => now()->subDay(), 'is_active' => true]);
        SeasonOffer::create(['title' => 'Off', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => false]);

        $this->assertNull($this->getJson('/api/site')->json('data.offer'));
    }

    public function test_the_title_is_used_when_there_is_no_top_bar_text(): void
    {
        SeasonOffer::create(['title' => 'Winter sale', 'banner_url' => '/trip/everest-base-camp-trek/', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);

        $offer = $this->getJson('/api/site')->json('data.offer');
        $this->assertSame('Winter sale', $offer['text']);
        $this->assertSame('/trip/everest-base-camp-trek/', $offer['url']);
    }
}
