<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResponsibleProjectPageTest extends TestCase
{
    use RefreshDatabase;

    private function media(string $name): Media
    {
        return Media::create(['disk' => 'public', 'directory' => 'media', 'visibility' => 'public', 'name' => $name, 'path' => "media/$name.webp", 'width' => 800, 'height' => 600, 'size' => 1000, 'type' => 'image/webp', 'ext' => 'webp', 'alt' => $name]);
    }

    public function test_a_project_page_sends_its_banner_text_and_gallery_in_order(): void
    {
        [$b, $p1, $p2] = [$this->media('banner'), $this->media('one'), $this->media('two')];
        Page::create(['slug' => 'covid-19-emergency-response', 'title' => 'Covid-19 Emergency Response', 'template' => 'responsible-project', 'status' => 'published', 'sections' => [
            'banner_media_id' => $b->id, 'body' => '<h2>What we did</h2><p>We delivered food packs.</p>', 'photo_ids' => [$p2->id, $p1->id],
        ]]);

        $d = $this->getJson('/api/pages/covid-19-emergency-response')->assertOk()->assertJsonPath('data.template', 'responsible-project')->assertJsonPath('data.title', 'Covid-19 Emergency Response')->json('data.data');
        $this->assertStringContainsString('We delivered food packs.', $d['html']);
        $this->assertSame($b->url, $d['banner']['url']);
        $this->assertSame('Photo gallery', $d['gallery_title']);
        $this->assertSame([$p2->url, $p1->url], array_column($d['photos'], 'url'));
    }

    public function test_a_page_with_only_a_title_has_no_banner_text_or_gallery(): void
    {
        Page::create(['slug' => 'earthquake-relief', 'title' => 'Earthquake Relief', 'template' => 'responsible-project', 'status' => 'published', 'sections' => []]);
        $d = $this->getJson('/api/pages/earthquake-relief')->assertOk()->json('data.data');
        $this->assertNull($d['banner']);
        $this->assertSame('', $d['html']);
        $this->assertSame([], $d['photos']);
    }

    public function test_the_project_page_is_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::create(['slug' => 'porters', 'title' => 'Porters', 'template' => 'responsible-project', 'status' => 'published', 'sections' => []]);
        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Banner picture')->assertSee('Photo gallery')
            ->fillForm(['sections.body' => '<p>Fair pay.</p>'])->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('Fair pay.', Page::find($page->id)->sections['body']);
    }
}
