<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdLandingPageTest extends TestCase
{
    use RefreshDatabase;

    private function trip(): Trip
    {
        $nepal = Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal']);

        return Trip::firstOrCreate(['slug' => 'everest-base-camp-trek'], ['title' => 'Everest Base Camp Trek', 'duration_days' => 14, 'destination_id' => $nepal->id, 'status' => 'published']);
    }

    public function test_the_ad_page_is_seeded_and_hidden_from_search_engines(): void
    {
        $this->trip();
        $d = $this->getJson('/api/pages/everest-base-camp-trek-ad')->assertOk()->json('data');

        $this->assertSame('ad-landing', $d['template']);
        $this->assertTrue($d['seo']['noindex']);
        $this->assertSame('everest-base-camp-trek', $d['data']['trip']);
        $this->assertSame('Available now', $d['content']['chat_status']);
        $this->assertStringContainsString('/terms-and-conditions/', $d['data']['legal']);
        $this->assertNotContains('/everest-base-camp-trek-ad/', array_column($this->getJson('/api/sitemap')->json('data'), 'path'));
    }

    public function test_the_fields_can_be_changed_in_the_admin(): void
    {
        $this->trip();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'everest-base-camp-trek-ad')->firstOrFail();

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertSee('Trip this page advertises')
            ->fillForm(['sections.heading' => 'Walk to Everest', 'sections.price' => 'USD 1,380', 'sections.button_label' => 'Ask us', 'sections.chat_status' => 'Online', 'sections.reviews_show' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $c = $this->getJson('/api/pages/everest-base-camp-trek-ad')->assertOk()->json('data.content');
        $this->assertSame(['Walk to Everest', 'USD 1,380', 'Ask us', 'Online', false], [$c['heading'], $c['price'], $c['button_label'], $c['chat_status'], $c['reviews_show']]);
        $this->assertSame('What is included in the price?', $c['chat_questions'][0]);
        $this->assertSame('Home', $c['nav'][0]['label']);
    }

    public function test_chosen_reviews_are_shown_in_the_chosen_order(): void
    {
        $this->trip();
        [$a, $b] = collect(['Ann', 'Bob'])->map(fn ($n) => Review::create(['name' => $n, 'rating' => 5, 'body' => '<p>Great &amp; easy</p>', 'source' => 'tripadvisor']))->all();
        $page = Page::where('slug', 'everest-base-camp-trek-ad')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, ['review_ids' => [$b->id, $a->id]])]);

        $r = $this->getJson('/api/pages/everest-base-camp-trek-ad')->assertOk()->json('data.data.reviews');
        $this->assertSame(['Bob', 'Ann'], array_column($r, 'name'));
        $this->assertSame('Great & easy', $r[0]['body']);
        $this->assertSame('Tripadvisor', $r[0]['source']);
    }
}
