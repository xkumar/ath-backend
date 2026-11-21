<?php

namespace Tests\Feature;

use App\Forms\SpamGuard;
use App\Models\EmailLog;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Page;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NewsletterPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_comes_with_the_headline_the_ticks_and_the_four_cards(): void
    {
        $d = $this->getJson('/api/pages/newsletter')->assertOk()->assertJsonPath('data.template', 'newsletter')->json('data');
        $x = $d['data'];

        $this->assertSame('Your next Himalayan adventure starts in your inbox', $d['content']['heading']);
        $this->assertSame('Join the list', $d['content']['card_title']);
        $this->assertSame('/privacy-policy/', $d['content']['note_link_url']);
        $this->assertArrayNotHasKey('ticks', $x);   // the page has no ticked points
        $this->assertSame(['Trek guides and tips', 'New departures first', 'Seasonal offers', 'Stories from the trail'], array_column($x['gets'], 'title'));
        $this->assertSame(['trip-altitude', 'ui-calendar', 'ui-tag', 'ui-chat'], array_column($x['gets'], 'icon'));
        $this->assertStringContainsString('/storage/newsletter/hero.webp', $x['hero']['url']);
    }

    public function test_the_newsletter_form_asks_for_interests_and_a_sign_up_with_them_is_saved_without_any_email(): void
    {
        $this->seed(DatabaseSeeder::class);   // the form comes from the seeder, the interests from the page's migration
        $form = Form::where('slug', 'newsletter')->firstOrFail();
        $this->assertSame(['name', 'email', 'interests', 'page'], array_column($form->fields, 'name'));
        $options = collect($form->fields)->firstWhere('name', 'interests')['options'];
        $this->assertCount(7, $options);

        $token = SpamGuard::issueToken($form);
        $this->travel(10)->seconds();
        $r = $this->postJson('/api/forms/newsletter/submit', ['_t' => $token, 'context' => ['page_url' => 'https://example.com/newsletter/'],
            'data' => ['name' => 'Ana Silva', 'email' => 'ana@example.com', 'interests' => ['Nepal treks', 'Offers and deals']]])->assertOk();

        $this->assertSame('Thank you, Ana Silva!', $r->json('title'));
        $e = FormSubmission::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('Nepal treks, Offers and deals', collect($e->fields)->firstWhere('name', 'interests')['display']);
        $this->assertSame(0, EmailLog::count());   // nothing is emailed: the sign-ups are only listed in Forms > Entries

        // an interest that is not in the list is refused
        $this->travel(2)->minutes();
        $token = SpamGuard::issueToken($form);
        $this->travel(10)->seconds();
        $this->postJson('/api/forms/newsletter/submit', ['_t' => $token, 'data' => ['name' => 'Bo Lin', 'email' => 'bo@example.com', 'interests' => ['Not an option']]])->assertStatus(422);
    }

    public function test_the_page_can_be_edited_in_the_admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $page = Page::where('slug', 'newsletter')->firstOrFail();

        Livewire::test(\App\Filament\Resources\Pages\Pages\EditPage::class, ['record' => $page->id])->assertSuccessful()
            ->assertSee('Sign-up card')->assertSee('What you will get')->assertSee('Picture behind the card')
            ->fillForm(['sections.card_title' => 'Subscribe today'])->call('save')->assertHasNoFormErrors();

        $d = $this->getJson('/api/pages/newsletter')->assertOk()->json('data');
        $this->assertSame('Subscribe today', $d['content']['card_title']);
        $this->assertCount(4, $d['data']['gets']);   // saving keeps the cards
    }
}
