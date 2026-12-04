<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\Slug;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PageTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_keeps_its_own_template_fields_and_is_served_by_the_api(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'video-reviews')->firstOrFail(); // made by the migration

        Livewire::test(EditPage::class, ['record' => $page->getKey()])
            ->assertSee('Heading (H1)')
            ->fillForm(['sections.heading' => 'Hello', 'sections.intro' => 'Intro here'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Hello', $page->fresh()->sections['heading']);
        $this->assertTrue(Slug::where('slug', 'video-reviews')->where('type', 'page')->exists());

        $d = $this->getJson('/api/pages/video-reviews')->assertOk()->json('data');
        $this->assertSame('video-reviews', $d['template']);
        $this->assertSame('Hello', $d['content']['heading']);
        $this->assertSame('Plan your trip with a local expert', $d['content']['cta_title']); // a field left empty shows its default
        $this->assertArrayHasKey('items', $d['data']);
    }

    public function test_video_review_chips_list_the_trip_with_most_videos_first(): void
    {
        \App\Models\VideoReview::query()->get()->each->delete();
        $nepal = \App\Models\Destination::firstOrCreate(['slug' => 'nepal'], ['name' => 'Nepal']);
        $one = \App\Models\Trip::create(['title' => 'One Video Trek', 'slug' => 'one-video-trek', 'duration_days' => 5, 'destination_id' => $nepal->id]);
        $many = \App\Models\Trip::create(['title' => 'Three Video Trek', 'slug' => 'three-video-trek', 'duration_days' => 5, 'destination_id' => $nepal->id]);
        foreach ([$one, $many, $many, $many] as $i => $trip) {
            \App\Models\VideoReview::create(['title' => "Video {$i}", 'youtube_url' => "https://www.youtube.com/watch?v=video000{$i}", 'sort' => $i])
                ->trips()->attach($trip);
        }

        $this->getJson('/api/pages/video-reviews')->assertOk()
            ->assertJsonPath('data.data.trips', ['Three Video Trek', 'One Video Trek']);
    }

    public function test_draft_pages_are_not_public(): void
    {
        Page::create(['title' => 'Soon', 'slug' => 'soon', 'template' => 'default', 'status' => 'draft']);
        $this->getJson('/api/pages/soon')->assertNotFound();
    }
}
