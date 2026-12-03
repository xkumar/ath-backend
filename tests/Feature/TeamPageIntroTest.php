<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\User;
use App\Support\PageTemplates\TeamTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Meet our team": the short text under the title is rich text. */
class TeamPageIntroTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_short_text_is_a_rich_text_field(): void
    {
        $field = collect(TeamTemplate::fields())->first(fn ($f) => $f->getName() === 'sections.team_intro');

        $this->assertInstanceOf(\Filament\Forms\Components\RichEditor::class, $field);
    }

    public function test_rich_text_and_an_older_plain_text_both_reach_the_page(): void
    {
        $page = Page::updateOrCreate(['slug' => 'team'], ['title' => 'Team', 'template' => 'team', 'status' => 'published', 'sections' => ['intro' => '<p>Hello <strong>team</strong> <a href="/team/x/">link</a></p>']]);
        $this->assertSame('<p>Hello <strong>team</strong> <a href="/team/x/">link</a></p>', $this->getJson('/api/pages/team')->json('data.content.intro'));

        $page->update(['sections' => ['intro' => 'Plain & simple']]);   // typed before it was a rich text
        $this->assertSame('Plain & simple', $this->getJson('/api/pages/team')->json('data.content.intro'));

        $page->update(['sections' => []]);   // empty: the default text
        $this->assertSame(TeamTemplate::DEFAULTS['intro'], $this->getJson('/api/pages/team')->json('data.content.intro'));
    }

    public function test_the_text_is_saved_from_the_editor_and_an_empty_editor_saves_nothing(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        $page = Page::updateOrCreate(['slug' => 'team'], ['title' => 'Team', 'template' => 'team', 'status' => 'published', 'sections' => ['intro' => '<p>Old text</p>']]);
        $edit = fn () => \Livewire\Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id]);

        $edit()->call('save')->assertHasNoFormErrors();
        $this->assertSame('<p>Old text</p>', $page->fresh()->sections['intro']);

        $edit()->fillForm(['sections.team_intro' => '<p>New text</p>'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('<p>New text</p>', $page->fresh()->sections['intro']);

        $edit()->fillForm(['sections.team_intro' => '<p></p>'])->call('save')->assertHasNoFormErrors();
        $this->assertNull($page->fresh()->sections['intro'] ?? null);
    }

    /** The editor of the Team template must not get in the way of the plain boxes other templates use for the same value. */
    public function test_pages_with_a_plain_short_text_can_still_be_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        foreach (['blog', 'about', 'offers', 'video-reviews', 'why-ace'] as $template) {
            $page = Page::updateOrCreate(['slug' => "check-{$template}"], ['title' => 'Check', 'template' => $template, 'status' => 'published', 'sections' => ['intro' => 'Plain & simple']]);
            \Livewire\Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->call('save')->assertHasNoFormErrors();
            $this->assertSame('Plain & simple', $page->fresh()->sections['intro'], $template);
        }
    }
}
