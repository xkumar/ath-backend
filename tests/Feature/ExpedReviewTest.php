<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Models\Review;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExpedReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_exped_review_can_be_added_in_the_admin_and_shows_on_the_home_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        HomepageSection::query()->delete();
        HomepageSection::create(['type' => 'testimonials', 'sort' => 1, 'is_active' => true, 'data' => ['heading' => 'Loved by travellers worldwide']]);

        Livewire::test(\App\Filament\Resources\Reviews\Pages\ManageReviews::class)
            ->callAction('create', ['name' => 'Jonas Weber', 'rating' => 5, 'source' => 'exped', 'body' => 'A well organised trek.'])
            ->assertHasNoFormErrors();

        $this->assertSame('exped', Review::where('name', 'Jonas Weber')->value('source'));
        $sources = collect($this->getJson('/api/home')->assertOk()->json('data.testimonials.sources'));
        $this->assertSame('Jonas Weber', $sources->firstWhere('source', 'exped')['reviews'][0]['name']);
    }

    public function test_a_review_site_can_be_switched_off_for_the_home_page_and_the_reviews_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        HomepageSection::query()->delete();
        $s = HomepageSection::create(['type' => 'testimonials', 'sort' => 1, 'is_active' => true, 'data' => ['heading' => 'Loved']]);
        foreach (['tripadvisor', 'google', 'exped'] as $src) {
            \App\Models\Setting::create(['key' => "{$src}_review_count", 'value' => 10]);
            Review::create(['name' => "Reviewer {$src}", 'rating' => 5, 'source' => $src, 'body' => 'Great trip.', 'reviewed_at' => '2026-03-01']);
        }
        $page = \App\Models\Page::where('template', 'reviews')->first() ?? \App\Models\Page::create(['title' => 'Customer reviews', 'slug' => 'reviews', 'template' => 'reviews', 'status' => 'published']);

        $home = fn () => collect($this->getJson('/api/home')->json('data.testimonials.sources'))->pluck('source')->all();
        $rv = fn () => $this->getJson('/api/pages/reviews')->assertOk()->json('data.data');
        $this->assertEqualsCanonicalizing(['tripadvisor', 'google', 'exped'], $home());
        $this->assertEqualsCanonicalizing(['tripadvisor', 'google', 'exped'], $rv()['sources']);

        Livewire::test(\App\Filament\Resources\HomepageSections\Pages\EditHomepageSection::class, ['record' => $s->id])
            ->fillForm(['data.show_exped' => false])->call('save')->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['tripadvisor', 'google'], $home());
        $c = $rv();
        $this->assertEqualsCanonicalizing(['tripadvisor', 'google'], $c['sources'], json_encode(['sites' => array_column($c['sites'], 'id'), 'n' => count($c['reviews']), 'keys' => array_keys($c), 'hidden' => \App\Models\Review::hiddenSources()]));
        $this->assertNotContains('exped', array_column($c['sites'], 'id'));
        $this->assertNotContains('Reviewer exped', array_column($c['reviews'], 'name'));
        $this->assertSame(20, array_sum(array_column($c['sites'], 'count')));   // the total counts only the sites that are shown (10 + 10)
    }
}
