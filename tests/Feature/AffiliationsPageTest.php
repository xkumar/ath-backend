<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AffiliationsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_fifteen_organisations_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/affiliations')->assertOk()->assertJsonPath('data.template', 'affiliations')->json('data');
        $items = $d['data']['items'];

        $this->assertSame('Affiliation', $d['content']['heading']);
        $this->assertStringContainsString('associated with various national and international', $d['content']['lead']);
        $this->assertCount(15, $items);
        $this->assertSame(['Travel Life', 'Travel Life logo'], [$items[0]['name'], $items[0]['logo']['alt']]);
        $this->assertSame('Ministry of Culture, Tourism & Civil Aviation (MoTCA)', $items[3]['name']);
        $this->assertStringContainsString('href="https://www.sambhavnepal.org/"', $items[7]['html']);   // links in the description are kept
        $this->assertNull($d['data']['banner']);
    }

    public function test_an_organisation_without_a_name_is_left_out_and_an_empty_description_is_blank(): void
    {
        $m = Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => 'n', 'path' => 'x/n.webp', 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 300, 'height' => 100, 'alt' => '']);
        $page = Page::where('slug', 'affiliations')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, ['items' => [
            ['name' => 'New body', 'logo' => $m->id, 'description' => '<p></p>'],
            ['name' => '', 'description' => '<p>No name</p>'],
        ]])]);

        $items = $this->getJson('/api/pages/affiliations')->assertOk()->json('data.data.items');
        $this->assertCount(1, $items);
        $this->assertSame('New body logo', $items[0]['logo']['alt']);   // no description in the library: the name is used
        $this->assertSame('', $items[0]['html']);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'affiliations')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Organisations')->assertSee('Cover picture (optional)')
            ->fillForm(['sections.heading' => 'Our affiliations'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/affiliations')->assertOk()->json('data');
        $this->assertSame('Our affiliations', $d['content']['heading']);
        $this->assertCount(15, $d['data']['items']);   // saving keeps the organisations
    }
}
