<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LegalDocumentsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_government_documents_and_membership_certificates_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/legal-documents')->assertOk()->assertJsonPath('data.template', 'legal-documents')->json('data');
        $g = $d['data']['groups'];

        $this->assertSame('Legal Documents', $d['content']['heading']);
        $this->assertStringContainsString('trading name of Ace the Himalaya Trekking', $d['content']['lead']);
        $this->assertStringContainsString('government licensed trekking and touring company', $d['content']['body_text']);
        $this->assertSame(['Documents from Government Authorities', 'Membership Certificates'], array_column($g, 'heading'));
        $this->assertSame([11, 9], array_map(fn ($x) => count($x['photos']), $g));
        $this->assertSame('lg-membership-certificates', $g[1]['id']);   // the jump link points at it
        $this->assertSame('Company registration certificate', $g[0]['photos'][0]['caption']);
        $this->assertNull($d['data']['banner']);
    }

    public function test_a_group_without_pictures_or_a_heading_is_left_out_and_captions_come_from_the_library(): void
    {
        $m = Media::create(['disk' => 'public', 'directory' => 'x', 'visibility' => 'public', 'name' => 'n', 'path' => 'x/n.webp', 'ext' => 'webp', 'type' => 'image/webp', 'size' => 1, 'width' => 600, 'height' => 800, 'alt' => 'VAT certificate', 'caption' => null]);
        $page = Page::where('slug', 'legal-documents')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, ['groups' => [
            ['heading' => 'Tax', 'photo_ids' => [$m->id, 99999]],
            ['heading' => 'Empty group', 'photo_ids' => []],
            ['heading' => '', 'photo_ids' => [$m->id]],
        ]])]);

        $g = $this->getJson('/api/pages/legal-documents')->assertOk()->json('data.data.groups');
        $this->assertCount(1, $g);
        $this->assertSame(['Tax', 1, 'VAT certificate'], [$g[0]['heading'], count($g[0]['photos']), $g[0]['photos'][0]['caption']]);   // no caption: the description
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'legal-documents')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Groups of documents')->assertSee('Cover picture (optional)')
            ->fillForm(['sections.heading' => 'Our legal documents'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/legal-documents')->assertOk()->json('data');
        $this->assertSame('Our legal documents', $d['content']['heading']);
        $this->assertSame([11, 9], array_map(fn ($x) => count($x['photos']), $d['data']['groups']));   // saving keeps the documents
    }
}
