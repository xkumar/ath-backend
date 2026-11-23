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
        $field = collect(TeamTemplate::fields())->first(fn ($f) => $f->getName() === 'sections.intro');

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
}
