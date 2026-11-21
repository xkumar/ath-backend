<?php

namespace Tests\Feature;

use App\Models\Page;
use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AboutAwardPhotosTest extends TestCase
{
    use RefreshDatabase;

    public function test_award_photos_are_returned_for_the_slider_and_years_are_gone(): void
    {
        $m = Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => 'a', 'path' => 'x/a.webp', 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 600, 'height' => 800, 'alt' => 'Award']);
        $page = Page::where('slug', 'about-us')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections ?? [], ['award_photos' => [['photo' => $m->id], ['photo' => null]]])]);

        $d = $this->getJson('/api/pages/about-us')->assertOk()->json('data');
        $this->assertCount(1, $d['data']['award_images']);
        $this->assertSame('Award', $d['data']['award_images'][0]['image']['alt']);
        $this->assertArrayNotHasKey('award_years', (array) $d['content']);
    }
}
