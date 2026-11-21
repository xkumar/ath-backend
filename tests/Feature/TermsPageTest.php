<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** /terms-and-conditions/ (docs/mockups/terms.html): the policy template with a version line and a notice. */
class TermsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_terms_page_comes_with_the_wording_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/terms-and-conditions')->assertOk()->assertJsonPath('data.template', 'policy')->json('data');
        $x = $d['data'];

        $this->assertSame('Terms and Conditions', $d['title']);
        $this->assertCount(24, $x['toc']);
        $this->assertSame('Booking (Nepal Trips)', $x['toc'][0]['title']);
        $this->assertSame('Applicable Law and Competent Jurisdiction', $x['toc'][23]['title']);
        $this->assertStringContainsString('NON-REFUNDABLE', $x['html']);
        $this->assertStringContainsString('<div class="bs-table">', $x['html']);   // the comparison table sits in the scroller
        $this->assertStringContainsString('Last updated 13 August 2026', $x['updated']);   // rich text
        $this->assertStringContainsString('Flooding in Nepal', $x['notice']['title']);
        $this->assertStringContainsString('five (5) years', $x['notice']['html']);
        $this->assertArrayNotHasKey('end_note', $x);   // no box at the end

        $this->assertArrayNotHasKey('groups', $x);   // the contents list is made from the headings only
    }

    public function test_the_extras_are_optional(): void
    {
        Page::create(['title' => 'Cookies', 'slug' => 'cookies', 'template' => 'policy', 'status' => 'published', 'sections' => ['body' => '<h2>One</h2><p>a</p><h2>Two</h2><p>b</p>', 'notice' => '<p></p>']]);

        $x = $this->getJson('/api/pages/cookies')->json('data.data');
        $this->assertArrayNotHasKey('lead', $x);   // there is no introduction field
        $this->assertNull($x['updated']);
        $this->assertNull($x['notice']);       // an empty box is no notice
        $this->assertSame(['One', 'Two'], array_column($x['toc'], 'title'));   // the list follows the Heading 2s
    }

    public function test_the_terms_are_edited_in_the_admin_including_the_new_fields(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'terms-and-conditions')->first();

        Livewire::test(EditPage::class, ['record' => $page->id])->assertSee('Notice above the text')
            ->fillForm(['sections.updated' => '<p>Last updated 1 December 2026 · <a href="/terms-and-conditions-old/">Previous terms</a></p>', 'sections.notice_title' => '', 'sections.notice' => ''])->call('save')->assertHasNoFormErrors();

        $x = $this->getJson('/api/pages/terms-and-conditions')->json('data.data');
        $this->assertStringContainsString('Last updated 1 December 2026', $x['updated']);
        $this->assertMatchesRegularExpression('#<a href="/terms-and-conditions-old/"[^>]*>Previous terms</a>#', $x['updated']);   // the link is written in the field itself
        $this->assertNull($x['notice']);   // the notice is switched off by emptying it
    }
}
