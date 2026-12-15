<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewsPageTest extends TestCase
{
    use RefreshDatabase;

    private function review(array $o = []): Review
    {
        return Review::create($o + ['name' => 'Anna Berg', 'rating' => 5, 'title' => 'Great trek', 'body' => 'We loved every day of it.', 'source' => 'tripadvisor', 'reviewed_at' => '2026-03-10']);
    }

    public function test_the_page_lists_the_reviews_with_the_review_sites_and_the_total_filled_in(): void
    {
        foreach (['tripadvisor' => 3615, 'google' => 771, 'trustpilot' => 161, 'exped' => 19] as $k => $n) {
            Setting::create(['key' => "{$k}_review_count", 'value' => $n]);
            Setting::create(['key' => "{$k}_url", 'value' => "https://example.com/{$k}"]);
        }
        $this->review();
        $this->review(['name' => 'Li Wei', 'source' => 'google', 'rating' => 4, 'title' => null, 'country' => 'China', 'reviewed_at' => null]);

        $d = $this->getJson('/api/pages/reviews')->assertOk()->assertJsonPath('data.template', 'reviews')->json('data');
        $x = $d['data'];

        $this->assertSame('What travellers say about us', $d['content']['heading']);
        $this->assertSame('4,500', $x['total']);   // 4,566 reviews on the sites, rounded down to a hundred
        $this->assertSame('Rated 5 out of 5 by more than 4,500 travellers', $x['texts']['summary_title']);
        $this->assertStringContainsString('More than 4,500 travellers have shared', $x['texts']['lead']);
        $this->assertSame(['tripadvisor', 'google', 'trustpilot', 'exped'], array_column($x['sites'], 'id'));
        $this->assertSame(3615, $x['sites'][0]['count']);
        $this->assertSame(['https://example.com/tripadvisor', 'https://example.com/google'], [$x['tripadvisor_url'], $x['google_url']]);
        $this->assertCount(2, $x['reviews']);
        $this->assertSame(['Anna Berg', 'Mar 2026', 'tripadvisor'], [$x['reviews'][0]['name'], $x['reviews'][0]['date'], $x['reviews'][0]['source']]);   // dated reviews first
        $this->assertEqualsCanonicalizing(['tripadvisor', 'google'], $x['sources']);   // the filter buttons are only for sites that have a review
    }

    public function test_without_review_counts_the_texts_leave_out_the_total_and_an_empty_review_is_not_listed(): void
    {
        $this->review(['body' => '   ']);   // nothing to read
        $this->review(['body' => '<p>Honest and <b>friendly</b>.</p>']);

        $x = $this->getJson('/api/pages/reviews')->assertOk()->json('data.data');
        $this->assertSame('', $x['total']);
        $this->assertSame('Real reviews from Tripadvisor, Google, Trustpilot and Exped Review. travellers have shared their experience.', preg_replace('/\s+/', ' ', $x['texts']['lead']));
        $this->assertCount(1, $x['reviews']);
        $this->assertSame('Honest and friendly.', $x['reviews'][0]['body']);   // text only
    }

    public function test_total_reviews_is_the_total_of_all_four_review_counts_rounded_down_to_a_hundred(): void
    {
        foreach (['tripadvisor' => 3747, 'google' => 869, 'trustpilot' => 161, 'exped' => 50] as $k => $n) {
            Setting::create(['key' => "{$k}_review_count", 'value' => $n]);
        }
        \App\Models\HomepageSection::updateOrCreate(['type' => 'testimonials'], ['data' => ['show_trustpilot' => false, 'show_exped' => false]]);   // two sites switched off on the page
        $page = \App\Models\Page::where('slug', 'reviews')->first();
        $page->update(['sections' => ['summary_title' => 'Rated 5 out of 5 by more than {total-reviews} travellers', 'lead' => 'Over {total-reviews} reviews.']]);

        $x = $this->getJson('/api/pages/reviews')->assertOk()->json('data.data');
        $this->assertSame('Rated 5 out of 5 by more than 4,800 travellers', $x['texts']['summary_title']);   // 4,827 rounded down, and counts the sites that are switched off
        $this->assertSame('Over 4,800 reviews.', $x['texts']['lead']);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'reviews')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Rating summary')->assertSee('Box at the bottom')->assertSee('Reviews & Trust > Reviews')
            ->fillForm(['sections.heading' => 'Reviews of Ace the Himalaya'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Reviews of Ace the Himalaya', $this->getJson('/api/pages/reviews')->assertOk()->json('data.content.heading'));
    }

    public function test_a_page_that_already_has_a_reserved_word_can_be_saved_but_a_new_one_cannot_take_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $blog = Page::where('slug', 'blog')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $blog->id])->fillForm(['seo.title' => 'Blog'])->call('save')->assertHasNoFormErrors();

        $other = Page::where('slug', 'about-us')->firstOrFail();
        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $other->id])->fillForm(['slug' => 'reviews'])->call('save')->assertHasFormErrors(['slug']);
    }
}
