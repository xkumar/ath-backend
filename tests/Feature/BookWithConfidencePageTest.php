<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BookWithConfidencePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_promises_questions_and_reasons_of_the_current_website(): void
    {
        $d = $this->getJson('/api/pages/book-with-confidence')->assertOk()->assertJsonPath('data.template', 'book-with-confidence')->json('data');

        $this->assertSame('Book with Confidence', $d['content']['heading']);
        $this->assertSame('Frequently Asked Questions', $d['content']['faq_heading']);
        $this->assertSame('Why travel with us?', $d['content']['why_heading']);
        $this->assertStringContainsString('you’re in safe hands', $d['content']['lead']);
        $this->assertCount(9, $d['data']['promises']);
        $this->assertSame(['Guaranteed Departures', 'why-check'], [$d['data']['promises'][0]['title'], $d['data']['promises'][0]['icon']]);
        $this->assertCount(14, $d['data']['faqs']);
        $this->assertCount(4, $d['data']['reasons']);
        $this->assertSame('/about-us/', $d['data']['reasons'][0]['link_url']);
        $this->assertNull($d['data']['banner']);   // the cover picture is optional and not used
    }

    public function test_rows_without_their_text_are_left_out(): void
    {
        $page = Page::where('slug', 'book-with-confidence')->firstOrFail();
        $page->update(['sections' => array_merge($page->sections, [
            'promises' => [['title' => 'Kept', 'text' => 'Yes', 'icon' => null], ['title' => 'No text', 'text' => '']],
            'faqs' => [['question' => 'Only a question', 'answer' => '']],
        ])]);

        $d = $this->getJson('/api/pages/book-with-confidence')->assertOk()->json('data.data');
        $this->assertSame(['Kept'], array_column($d['promises'], 'title'));
        $this->assertSame([], $d['faqs']);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'book-with-confidence')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('The promises')->assertSee('Frequently asked questions')->assertSee('Why travel with us?')->assertSee('Cover picture (optional)')
            ->fillForm(['sections.heading' => 'Book with total confidence'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/book-with-confidence')->assertOk()->json('data');
        $this->assertSame('Book with total confidence', $d['content']['heading']);
        $this->assertCount(9, $d['data']['promises']);   // saving keeps the cards, questions and reasons
        $this->assertCount(14, $d['data']['faqs']);
    }
}
