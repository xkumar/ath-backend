<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FleetsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_fleets_page_comes_with_the_banner_and_seven_vehicles_and_the_default_wording(): void
    {
        $d = $this->getJson('/api/pages/our-fleets')->assertOk()->assertJsonPath('data.template', 'fleets')->json('data');

        $this->assertSame('Our Fleets', $d['content']['heading']);
        $this->assertStringContainsString('in association with Ace Transport', $d['content']['lead']);
        $this->assertStringContainsString('smooth ride is ensured', $d['content']['body_text']);
        $this->assertArrayNotHasKey('banner', $d['data']);   // the page has no cover picture
        $this->assertCount(7, $d['data']['vehicles']);
        $this->assertSame('Volvo 9700 coach', $d['data']['vehicles'][0]['caption']);
        $this->assertSame('Volvo 9700 coach', $d['data']['vehicles'][0]['image']['alt']);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'our-fleets')->firstOrFail();

        // the pictures are picked from the media library (the picker is exercised by the library's own tests): here the texts
        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()->assertSee('Pictures of the fleet')
            ->fillForm(['sections.heading' => 'Our vehicles'])
            ->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/our-fleets')->assertOk()->json('data');
        $this->assertSame('Our vehicles', $d['content']['heading']);
        $this->assertCount(7, $d['data']['vehicles']);   // saving the texts keeps the pictures
    }

    public function test_the_pictures_follow_the_order_picked_and_take_their_names_from_the_library(): void
    {
        $mk = fn (string $n, string $alt, ?string $cap = null) => Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => $n, 'path' => "x/$n.webp", 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 800, 'height' => 600, 'alt' => $alt, 'caption' => $cap]);
        [$a, $b] = [$mk('a', 'Toyota Landcruiser', 'Landcruiser 4x4'), $mk('b', 'Hiace van')];
        $page = Page::where('slug', 'our-fleets')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, ['photo_ids' => [$b->id, 99999, $a->id]])]);   // an id that no longer exists is left out

        $v = $this->getJson('/api/pages/our-fleets')->assertOk()->json('data.data.vehicles');
        $this->assertCount(2, $v);
        $this->assertSame(['Hiace van', 'Toyota Landcruiser'], array_column(array_column($v, 'image'), 'alt'));
        $this->assertSame(['Hiace van', 'Landcruiser 4x4'], array_column($v, 'caption'));   // the caption, else the description
    }
}
