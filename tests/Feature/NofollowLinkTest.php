<?php

namespace Tests\Feature;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Models\Page;
use App\Models\User;
use App\Support\Editor\NofollowLinkPlugin;
use App\Support\PostBody;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NofollowLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_link_window_of_every_text_editor_has_a_no_follow_box(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'sustainability-policy')->firstOrFail();

        // saving a text that has a nofollow link keeps it
        Livewire::test(EditPage::class, ['record' => $page->id])->assertSuccessful()
            // the editor's own link button is replaced by ours: its window has the extra box
            ->assertFormFieldExists('sections.body', function (RichEditor $editor): bool {
                $this->assertContains(NofollowLinkPlugin::class, array_map('get_class', $editor->getPlugins()));
                $this->assertStringContainsString('shouldNofollow', (string) $editor->getTools()['link']->getJsHandler());

                return true;
            })
            // the window takes the new box
            ->callFormComponentAction('sections.body', 'link', data: ['url' => 'https://example.com', 'shouldOpenInNewTab' => true, 'shouldNofollow' => true], arguments: ['editorSelection' => ['head' => 1, 'anchor' => 4]])
            ->assertHasNoFormComponentActionErrors()
            ->fillForm(['sections.body' => '<h2>One</h2><p><a href="https://example.com" rel="nofollow">Paid link</a> and <a href="https://example.org">plain</a>.</p>'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertStringContainsString('rel="nofollow"', $page->fresh()->sections['body']);
    }

    public function test_the_article_text_keeps_nofollow_on_a_marked_link_only(): void
    {
        $html = PostBody::prepare('<p><a href="https://a.test" rel="nofollow">A</a> <a href="https://b.test">B</a> <a href="#top">C</a></p>')['html'];

        $this->assertStringContainsString('<a href="https://a.test" rel="noopener nofollow" target="_blank">A</a>', str_replace('target="_blank" rel="noopener nofollow"', 'rel="noopener nofollow" target="_blank"', $html));
        $this->assertMatchesRegularExpression('~<a href="https://b.test"[^>]*rel="noopener"~', $html);
        $this->assertDoesNotMatchRegularExpression('~b\.test"[^>]*nofollow~', $html);
    }
}
