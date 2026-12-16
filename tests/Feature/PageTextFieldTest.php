<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The "Text" field under the introduction (About us, Our fleets, Legal documents) is rich text. */
class PageTextFieldTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_text_field_is_rich_text_and_reaches_the_website_as_it_was_written(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');

        foreach (['about-us' => 'tagline', 'our-fleets' => 'body_text', 'legal-documents' => 'body_text'] as $slug => $key) {
            $page = Page::where('slug', $slug)->firstOrFail();
            $html = '<p>Written with <strong>bold</strong> words.</p>';
            Livewire::test(EditPage::class, ['record' => $page->id])->fillForm(["sections.{$key}" => $html])->call('save')->assertHasNoFormErrors();

            $this->assertStringContainsString('<strong>bold</strong>', $this->getJson("/api/pages/{$slug}")->assertOk()->json("data.content.{$key}"), $slug);
        }
    }

    public function test_saving_a_page_whose_text_was_never_written_keeps_the_layouts_own_text(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'our-fleets')->firstOrFail();
        $sections = $page->sections;
        unset($sections['body_text'], $sections['text']);
        $page->update(['sections' => $sections]);

        Livewire::test(EditPage::class, ['record' => $page->id])->call('save')->assertHasNoFormErrors();

        $this->assertStringContainsString('smooth ride is ensured', (string) $this->getJson('/api/pages/our-fleets')->json('data.content.body_text'));
    }
}
