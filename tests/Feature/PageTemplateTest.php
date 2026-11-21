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

    public function test_draft_pages_are_not_public(): void
    {
        Page::create(['title' => 'Soon', 'slug' => 'soon', 'template' => 'default', 'status' => 'draft']);
        $this->getJson('/api/pages/soon')->assertNotFound();
    }
}
