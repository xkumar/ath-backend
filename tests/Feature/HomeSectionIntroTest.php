<?php

namespace Tests\Feature;

use App\Filament\Resources\HomepageSections\Pages\EditHomepageSection;
use App\Models\HomepageSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Saving a home page section in the admin must not turn its plain-text introduction into an editor document (that crashed the home page). */
class HomeSectionIntroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        HomepageSection::query()->delete();
    }

    #[DataProvider('types')]
    public function test_saving_keeps_a_plain_text_introduction_as_text(string $type): void
    {
        $s = HomepageSection::create(['type' => $type, 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'Heading', 'intro' => 'A plain introduction.']]);

        Livewire::test(EditHomepageSection::class, ['record' => $s->id])->call('save')->assertHasNoFormErrors();

        $intro = $s->fresh()->data['intro'] ?? null;
        $this->assertIsString($intro, "the introduction of a $type section became ".gettype($intro));
        $this->assertStringContainsString('A plain introduction.', $intro);
    }

    public static function types(): array
    {
        return ['comparison' => ['comparison'], 'destinations' => ['destinations'], 'activities' => ['activities'], 'why_ace' => ['why_ace']];
    }

    public function test_the_faq_introduction_is_rich_text_in_its_own_field_and_saving_leaves_the_others_alone(): void
    {
        $s = HomepageSection::create(['type' => 'faq', 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'FAQ', 'intro_html' => '<p>Ask <a href="/contact-us/">us</a>.</p>', 'items' => [['question' => 'Q', 'answer' => 'A']]]]);

        Livewire::test(EditHomepageSection::class, ['record' => $s->id])->call('save')->assertHasNoFormErrors();

        $this->assertIsString($s->fresh()->data['intro_html']);
        $this->assertStringContainsString('Ask', $s->fresh()->data['intro_html']);
        $this->assertStringContainsString('<a href=', $this->getJson('/api/home')->json('data.faq.intro'));   // HTML reaches the page as before
    }

    public function test_the_home_page_survives_an_introduction_saved_as_an_editor_document(): void
    {
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'First part. ']]], ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Second part.']]]]];
        HomepageSection::create(['type' => 'comparison', 'is_active' => true, 'sort' => 1, 'data' => ['heading' => 'Options', 'intro' => $doc, 'rows' => [], 'options' => []]]);
        HomepageSection::create(['type' => 'destinations', 'is_active' => true, 'sort' => 2, 'data' => ['heading' => 'Places', 'intro' => $doc]]);

        $d = $this->getJson('/api/home')->assertOk()->json('data');
        $this->assertSame('Places', $d['destinations']['heading']);
        $this->assertSame('First part. Second part.', $d['destinations']['intro']);   // text, never an object
    }
}
