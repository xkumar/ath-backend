<?php

namespace Tests\Feature;

use App\Forms\SpamGuard;
use App\Models\EmailLog;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\Trip;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InquiryFormTest extends TestCase
{
    use RefreshDatabase;

    private Form $form;

    private bool $humanCheckPasses = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->form = Form::where('slug', 'trip-inquiry')->first();
        Http::fake(['challenges.cloudflare.com/*' => fn () => Http::response(['success' => $this->humanCheckPasses])]);
    }

    private function answers(array $o = []): array
    {
        return $o + ['full_name' => 'Anna Berg', 'nationality' => 'Germany', 'phone' => '+49 170 1234567', 'email' => 'anna@example.com',
            'how_found' => 'Tripadvisor', 'message' => 'We are 3 friends and want to trek in November. Which departure do you suggest?'];
    }

    /** Opens the form (gets the token), waits like a person would, and posts. */
    private function submit(array $data = [], array $extra = [], int $waitSeconds = 12)
    {
        $token = SpamGuard::issueToken($this->form);
        $this->travel($waitSeconds)->seconds();

        return $this->postJson('/api/forms/trip-inquiry/submit', $extra + [
            '_t' => $token, 'cf-turnstile-response' => 'ok',
            'context' => ['trip_title' => 'Everest Base Camp Trek - 14 Days', 'trip_slug' => 'everest-base-camp-trek', 'page_url' => 'https://example.com/trip/everest-base-camp-trek/'],
            'data' => $this->answers($data),
        ]);
    }

    public function test_the_form_definition_has_the_same_fields_as_the_live_website_and_no_secrets(): void
    {
        $r = $this->getJson('/api/forms/trip-inquiry')->assertOk()->json('data');

        $visible = collect($r['fields'])->where('type', '!=', 'hidden')->pluck('label')->all();
        $this->assertSame(['Full Name', 'Nationality', 'Phone Number', 'Email Address', 'How did you find Ace the Himalaya?', 'Message'], $visible);
        $this->assertSame('country', collect($r['fields'])->firstWhere('name', 'nationality')['type']);
        $this->assertSame('test-site', $r['settings']['turnstile_site_key']);
        $this->assertStringNotContainsString('test-secret', json_encode($r));
    }

    public function test_a_valid_inquiry_is_saved_and_two_emails_go_out_and_are_logged(): void
    {
        $this->submit()->assertOk()->assertJson(['ok' => true, 'title' => 'Thank you, Anna Berg']);

        $entry = FormSubmission::first();
        $this->assertSame(['Anna Berg', 'anna@example.com', '+49 170 1234567', 'Germany'], [$entry->name, $entry->email, $entry->phone, $entry->country]);
        $this->assertFalse($entry->is_spam);
        $this->assertSame(Trip::where('slug', 'everest-base-camp-trek')->value('id'), $entry->trip_id);
        $this->assertSame('Everest Base Camp Trek - 14 Days', collect($entry->fields)->firstWhere('name', 'trip')['display']);

        $logs = EmailLog::orderBy('id')->get();
        $this->assertSame(['marketing@acethehimalaya.com', 'anna@example.com'], $logs->pluck('to_email')->all());     // admin first, then the sender
        $this->assertSame(['sent', 'sent'], $logs->pluck('status')->all());
        $this->assertSame('Inquiry for Everest Base Camp Trek - 14 Days Ref: ATH-'.$entry->id, $logs[0]->subject);
        $this->assertSame('anna@example.com', $logs[0]->reply_to);                                               // admin can reply to the traveller
        $this->assertSame('Thank you for your inquiry about Everest Base Camp Trek - 14 Days Ref: ATH-'.$entry->id, $logs[1]->subject);
        $this->assertNull($logs[1]->reply_to);                                                                    // sent from a notification-only address
        $this->assertStringContainsString('Dear Anna Berg', $logs[1]->body_html);
        $this->assertStringContainsString('We are 3 friends', $logs[0]->body_html);                               // every answer is in the admin email
        $this->assertStringNotContainsString('/admin/form-submissions/', $logs[0]->body_html);                    // no "view entry" button
    }

    public function test_the_country_list_accepts_country_names_and_rejects_anything_else(): void
    {
        $this->submit(['nationality' => 'Nepal'])->assertOk();
        $this->submit(['nationality' => 'DR Congo', 'email' => 'c@example.com'])->assertOk();
        $this->submit(['nationality' => 'Atlantis', 'email' => 'd@example.com'])->assertStatus(422)->assertJsonValidationErrors(['data.nationality']);
    }

    public function test_wrong_answers_are_rejected_with_messages_per_field(): void
    {
        $r = $this->submit(['full_name' => '', 'email' => 'not-an-email', 'nationality' => 'Atlantis', 'phone' => 'abc'])->assertStatus(422);

        $r->assertJsonValidationErrors(['data.full_name', 'data.email', 'data.nationality', 'data.phone']);
        $this->assertSame(0, FormSubmission::count());
        $this->assertSame(0, EmailLog::count());
    }

    public function test_a_filled_honeypot_is_kept_as_spam_and_nothing_is_emailed(): void
    {
        $this->submit([], [SpamGuard::HONEYPOT => 'http://spam.example'])->assertOk();   // the bot sees the same friendly answer

        $this->assertTrue(FormSubmission::first()->is_spam);
        $this->assertStringContainsString('honeypot', FormSubmission::first()->spam_reason);
        $this->assertSame(0, EmailLog::count());
    }

    public function test_a_form_posted_instantly_or_without_a_token_is_spam(): void
    {
        $this->submit([], [], waitSeconds: 1)->assertOk();
        $this->assertStringContainsString('too fast', FormSubmission::first()->spam_reason);

        FormSubmission::query()->delete();
        $this->travel(1)->minute();
        $this->postJson('/api/forms/trip-inquiry/submit', ['cf-turnstile-response' => 'ok', 'data' => $this->answers(['email' => 'other@example.com'])])->assertOk();
        $this->assertStringContainsString('token', FormSubmission::first()->spam_reason);
        $this->assertSame(0, EmailLog::count());
    }

    public function test_an_expired_form_asks_the_visitor_to_reload(): void
    {
        $token = SpamGuard::issueToken($this->form);
        $this->travel(7)->hours();

        $this->postJson('/api/forms/trip-inquiry/submit', ['_t' => $token, 'cf-turnstile-response' => 'ok', 'data' => $this->answers()])
            ->assertStatus(422)->assertJsonValidationErrors(['form']);
    }

    public function test_the_human_check_must_pass(): void
    {
        $this->humanCheckPasses = false;
        $this->submit()->assertStatus(422)->assertJsonValidationErrors(['turnstile']);
        $this->assertSame(0, FormSubmission::count());

        $this->humanCheckPasses = true;
        $this->postJson('/api/forms/trip-inquiry/submit', ['_t' => SpamGuard::issueToken($this->form), 'data' => $this->answers()])->assertStatus(422);   // no answer at all
    }

    public function test_link_flooding_and_blocked_words_go_to_spam(): void
    {
        $this->submit(['message' => 'cheap http://a.example http://b.example http://c.example'])->assertOk();
        $this->assertStringContainsString('links', FormSubmission::first()->spam_reason);

        $this->form->update(['settings' => array_merge($this->form->settings, ['blocked_words' => "casino\ncrypto"])]);
        $this->submit(['message' => 'Best CRYPTO deals', 'email' => 'x@example.com'])->assertOk();
        $this->assertStringContainsString('crypto', FormSubmission::latest('id')->first()->spam_reason);
        $this->assertSame(0, EmailLog::count());
    }

    public function test_one_address_cannot_flood_the_form(): void
    {
        foreach (range(1, 6) as $i) {
            $this->submit(['email' => "p{$i}@example.com"])->assertOk();
        }
        $this->submit(['email' => 'p7@example.com'])->assertStatus(429);
        $this->assertSame(6, FormSubmission::count());
    }

    public function test_a_double_click_does_not_create_a_second_entry_or_email(): void
    {
        $this->submit()->assertOk();
        $this->submit()->assertOk();

        $this->assertSame(1, FormSubmission::count());
        $this->assertSame(2, EmailLog::count());
    }

    public function test_relabelling_a_field_in_the_admin_does_not_change_old_entries_but_new_ones_use_it(): void
    {
        $this->submit()->assertOk();
        $fields = collect($this->form->fields)->map(fn ($f) => $f['name'] === 'message' ? array_merge($f, ['label' => 'Your question']) : $f)->all();
        $this->form->update(['fields' => $fields]);

        $this->assertSame('Message', collect(FormSubmission::first()->fields)->firstWhere('name', 'message')['label']);
        $this->assertSame('Your question', collect($this->getJson('/api/forms/trip-inquiry')->json('data.fields'))->firstWhere('name', 'message')['label']);
    }

    public function test_the_private_trip_form_saves_an_entry_and_sends_its_own_two_emails(): void
    {
        $form = Form::where('slug', 'private-trip')->first();
        $token = SpamGuard::issueToken($form);
        $this->travel(10)->seconds();

        $this->postJson('/api/forms/private-trip/submit', ['_t' => $token, 'cf-turnstile-response' => 'ok',
            'context' => ['trip_title' => 'Everest Base Camp Trek - 14 Days', 'trip_slug' => 'everest-base-camp-trek', 'page_url' => 'https://x.test/'],
            'data' => ['departure_date' => now()->addMonths(4)->toDateString(), 'full_name' => 'Lena Fischer', 'email' => 'lena@example.com', 'phone' => '+49 151 2345678',
                'travellers' => '4', 'nationality' => 'Germany', 'how_found' => 'Google Search', 'comments' => 'Four friends, we want a private guide.'],
        ])->assertOk();

        $entry = FormSubmission::where('type', 'private-trip')->first();
        $this->assertSame(['Lena Fischer', 'lena@example.com', 'Germany'], [$entry->name, $entry->email, $entry->country]);
        $this->assertSame(['Private trip inquiry for Everest Base Camp Trek - 14 Days Ref: ATH-'.$entry->id, 'Thank you for your private trip inquiry about Everest Base Camp Trek - 14 Days Ref: ATH-'.$entry->id],
            EmailLog::orderBy('id')->pluck('subject')->all());

        // a past departure date is refused
        $this->travel(2)->minutes();
        $this->postJson('/api/forms/private-trip/submit', ['_t' => SpamGuard::issueToken($form), 'cf-turnstile-response' => 'ok',
            'data' => ['departure_date' => '2020-01-01', 'full_name' => 'A', 'email' => 'a@example.com', 'phone' => '+1 555 123 4567', 'travellers' => '2', 'nationality' => 'Nepal', 'how_found' => 'Others'],
        ])->assertStatus(422)->assertJsonValidationErrors(['data.departure_date']);
    }
}
