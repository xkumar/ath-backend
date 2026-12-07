<?php

namespace Tests\Feature;

use App\Filament\Resources\HomepageSections\Pages\EditHomepageSection;
use App\Models\HomepageSection;
use App\Models\User;
use App\Support\IconRegistry;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The home page section "Community support": text with buttons, a grid of photos and the major works, each with an icon. */
class CommunitySectionTest extends TestCase
{
    use RefreshDatabase;

    private function media(string $name): Media
    {
        return Media::create(['disk' => 'public', 'directory' => 'tests', 'visibility' => 'public', 'name' => $name, 'path' => "tests/$name.webp", 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 960, 'height' => 640, 'alt' => "Alt of $name"]);
    }

    private function community(array $data): HomepageSection
    {
        HomepageSection::query()->delete();

        return HomepageSection::create(['type' => 'community', 'is_active' => true, 'sort' => 1, 'data' => $data]);
    }

    public function test_the_six_community_icons_are_in_the_registry_and_the_default_section_uses_them(): void
    {
        $this->assertSame(['ambulance', 'graduate', 'health-lab', 'house', 'students', 'women'], collect(array_keys(IconRegistry::set('community')))->sort()->values()->all());

        $d = require database_path('data/community_support.php');
        $this->assertCount(6, $d['items']);
        foreach ($d['items'] as $item) {
            $this->assertTrue(IconRegistry::has('community', substr($item['icon'], strlen('community-'))), $item['icon']);
        }
    }

    public function test_the_migration_puts_the_section_just_before_the_blog_and_only_once(): void
    {
        HomepageSection::query()->delete();
        foreach (['hero', 'faq', 'expert', 'blog', 'newsletter'] as $i => $type) {
            HomepageSection::create(['type' => $type, 'sort' => $i, 'is_active' => true, 'data' => []]);
        }
        $earthquake = $this->media('earthquake');   // found by its file name
        $earthquake->update(['path' => '2026/11/earthquake.webp']);

        $migration = require database_path('migrations/2026_12_15_100002_community_support_section.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['hero', 'faq', 'expert', 'community', 'blog', 'newsletter'], HomepageSection::orderBy('sort')->pluck('type')->all());
        $this->assertCount(1, HomepageSection::where('type', 'community')->get());
        $d = HomepageSection::where('type', 'community')->first()->data;
        $this->assertContains($earthquake->id, array_column($d['photos'], 'image'));   // found by its file name; a photo that is not in the media library is left out for the admin to pick
        $this->assertLessThanOrEqual(4, count($d['photos']));
        $this->assertCount(6, $d['items']);
    }

    public function test_the_api_sends_the_text_buttons_photos_and_items(): void
    {
        $a = $this->media('aid');
        $b = $this->media('kids');
        $this->community([
            'eyebrow' => 'Community support', 'heading' => 'Giving back', 'intro_html' => '<p>Intro <a href="https://example.org/">link</a></p>',
            'button_label' => 'Visit', 'button_url' => 'https://example.org/', 'button2_label' => 'Volunteer', 'button2_url' => '/nepal/voluntourism-nepal/',
            'photos' => [['image' => $a->id], ['image' => $b->id], ['image' => 999999]],
            'items' => [
                ['icon' => 'community-women', 'text' => '<p>Empowered <strong>8,000+ women</strong>.</p>'],
                ['icon' => 'not-an-icon', 'text' => '<p>Unknown icon falls back.</p>'],
                ['icon' => 'community-house', 'text' => '<p></p>'],
            ],
        ]);

        $c = $this->getJson('/api/home')->assertOk()->json('data.community');
        $this->assertSame('Giving back', $c['heading']);
        $this->assertSame(['label' => 'Visit', 'url' => 'https://example.org/'], $c['button']);
        $this->assertSame('/nepal/voluntourism-nepal/', $c['button2']['url']);
        $this->assertStringContainsString('<a href="https://example.org/">', $c['intro']);
        $this->assertCount(2, $c['photos']);   // the picture that no longer exists is left out
        $this->assertSame('Alt of aid', $c['photos'][0]['alt']);
        $this->assertSame([['icon' => 'community-women', 'html' => 'Empowered <strong>8,000+ women</strong>.'], ['icon' => 'community-students', 'html' => 'Unknown icon falls back.']], $c['items']);   // no paragraph tags, empty lines dropped
    }

    public function test_a_section_without_items_or_switched_off_is_not_sent(): void
    {
        $this->community(['heading' => 'Empty', 'items' => []]);
        $this->assertNull($this->getJson('/api/home')->json('data.community'));

        HomepageSection::query()->update(['is_active' => false, 'data' => ['items' => [['icon' => 'community-house', 'text' => '<p>Text</p>']]]]);
        $this->assertNull($this->getJson('/api/home')->json('data.community'));
        $this->assertNotContains('community', $this->getJson('/api/home')->json('data.order'));
    }

    public function test_the_admin_form_saves_the_introduction_and_items_and_keeps_the_photos(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $m = $this->media('aid');
        $s = $this->community(['heading' => 'Old', 'photos' => [['image' => $m->id]], 'items' => []]);

        Livewire::test(EditHomepageSection::class, ['record' => $s->id])
            ->fillForm(['data.heading' => 'New heading', 'data.intro_html' => '<p>Saved <strong>intro</strong></p>', 'data.items' => [['icon' => 'community-ambulance', 'text' => '<p>Provided <strong>13 ambulances</strong>.</p>']]])
            ->call('save')->assertHasNoFormErrors();

        $d = $s->fresh()->data;
        $this->assertSame('New heading', $d['heading']);
        $this->assertStringContainsString('<strong>intro</strong>', $d['intro_html']);
        $c = $this->getJson('/api/home')->json('data.community');
        $this->assertSame('community-ambulance', $c['items'][0]['icon']);
        $this->assertCount(1, $c['photos']);   // the photo chosen before is still there
        $this->assertSame('Alt of aid', $c['photos'][0]['alt']);
    }
}
