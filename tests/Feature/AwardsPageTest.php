<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AwardsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_awards_local_awards_and_letters_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/awards')->assertOk()->assertJsonPath('data.template', 'awards')->json('data');
        $x = $d['data'];

        $this->assertSame('Awards and Achievements', $d['content']['heading']);
        $this->assertSame('Tripadvisor and Travelife', $d['content']['awards_label']);
        $this->assertStringContainsString('streak for Ace since 2012', $d['content']['lead']);
        $this->assertCount(15, $x['awards']);
        $this->assertSame(['2026', 'Traveler’s Choice Best of the Best Award 2026', true, 1], [$x['awards'][0]['label'], $x['awards'][0]['title'], $x['awards'][0]['featured'], count($x['awards'][0]['photos'])]);
        $this->assertSame(22, array_sum(array_map(fn ($a) => count($a['photos']), $x['awards'])));
        $this->assertCount(3, $x['local']['photos']);
        $this->assertSame('TAAN award 2021', $x['local']['photos'][0]['caption']);
        $this->assertCount(13, $x['community']['photos']);
        $this->assertNull($x['banner']);
    }

    public function test_pictures_take_their_captions_from_the_library_and_an_award_without_a_title_is_left_out(): void
    {
        $m = Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => 'n', 'path' => 'x/n.webp', 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 800, 'height' => 600, 'alt' => 'A letter', 'caption' => 'Letter from the school']);
        $page = Page::where('slug', 'awards')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, [
            'awards' => [['title' => 'Kept', 'label' => '2030', 'photo_ids' => [$m->id, 99999]], ['title' => '', 'label' => 'x']],
            'community_photo_ids' => [$m->id],
        ])]);

        $x = $this->getJson('/api/pages/awards')->assertOk()->json('data.data');
        $this->assertCount(1, $x['awards']);
        $this->assertCount(1, $x['awards'][0]['photos']);   // an id that no longer exists is left out
        $this->assertSame('Letter from the school', $x['community']['photos'][0]['caption']);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'awards')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Local awards')->assertSee('Appreciation from the community')->assertSee('Cover picture (optional)')
            ->fillForm(['sections.heading' => 'Our awards'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/awards')->assertOk()->json('data');
        $this->assertSame('Our awards', $d['content']['heading']);
        $this->assertCount(15, $d['data']['awards']);   // saving keeps the awards and their pictures
        $this->assertCount(13, $d['data']['community']['photos']);
    }
}
