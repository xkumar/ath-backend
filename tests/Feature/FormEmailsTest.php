<?php

namespace Tests\Feature;

use App\Forms\SpamGuard;
use App\Models\EmailLog;
use App\Models\Form;
use App\Models\FormSubmission;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The thank-you, the admin email and the traveller email of the three forms. No real email leaves the test: the mailer is "array". */
class FormEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
    }

    private function send(string $slug, array $data, array $context = []): array
    {
        $this->travel(2)->minutes();
        $token = SpamGuard::issueToken(Form::where('slug', $slug)->first());
        $this->travel(12)->seconds();

        return $this->postJson("/api/forms/{$slug}/submit", ['_t' => $token, 'cf-turnstile-response' => 'ok', 'context' => $context + ['page_url' => 'https://example.com/page/'], 'data' => $data])
            ->assertOk()->json();
    }

    public function test_no_real_email_is_sent_in_tests(): void
    {
        $this->assertSame('array', config('mail.default'));
        $this->send('contact', ['full_name' => 'Marco Bianchi', 'country' => 'Italy', 'phone' => '+39 347 555 0188', 'email' => 'marco@example.com', 'how_found' => 'Google Search', 'message' => 'Hello there, a question.']);

        $this->assertSame(['array'], EmailLog::pluck('mailer')->unique()->values()->all());
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(2, $sent);   // caught in memory, delivered nowhere

        // the staff email goes to the staff inbox, both emails come from the sending address, and travellers are never shown the staff inbox
        [$admin, $user] = $sent->map(fn ($m) => $m->getOriginalMessage())->all();
        $this->assertSame('marketing@acethehimalaya.com', $admin->getTo()[0]->getAddress());
        $this->assertSame(config('mail.from.address'), $admin->getFrom()[0]->getAddress());
        $this->assertSame(config('mail.from.address'), $user->getFrom()[0]->getAddress());
        $this->assertSame('marco@example.com', $user->getTo()[0]->getAddress());
        $this->assertStringNotContainsString('marketing@acethehimalaya.com', EmailLog::orderByDesc('id')->first()->body_html);
    }

    public function test_the_logo_travels_inside_the_email_so_it_shows_in_any_inbox(): void
    {
        $this->send('contact', ['full_name' => 'Marco Bianchi', 'country' => 'Italy', 'phone' => '+39 347 555 0188', 'email' => 'marco@example.com', 'how_found' => 'Google Search', 'message' => 'Hello there, a question.']);

        // what is stored (and previewed in the admin) links to the site; what is sent carries the picture as an attachment
        $this->assertStringContainsString('images/email-logo.png', EmailLog::first()->body_html);
        foreach (Mail::mailer('array')->getSymfonyTransport()->messages() as $m) {
            $mail = $m->getOriginalMessage();
            $this->assertMatchesRegularExpression('#<img src="cid:[^"]+"[^>]*alt="Ace the Himalaya"#', $mail->getHtmlBody());   // the mail library names the attachment's id itself
            $this->assertStringNotContainsString('images/email-logo.png', $mail->getHtmlBody());
            $this->assertCount(1, array_filter($mail->getAttachments(), fn ($a) => $a->getFilename() === 'ace-logo.png'));
        }
    }

    public function test_the_trip_inquiry_form(): void
    {
        $r = $this->send('trip-inquiry', ['full_name' => 'Jane Cooper', 'nationality' => 'United States', 'phone' => '+1 303 555 0142', 'email' => 'jane.cooper@example.com', 'how_found' => 'Google Search', 'message' => 'Two of us, March 2027. Is there a group departure?'],
            ['trip_title' => 'Everest Base Camp Trek - 14 Days', 'trip_slug' => 'everest-base-camp-trek']);
        $e = FormSubmission::first();
        $ref = 'ATH-'.$e->id;

        $this->assertSame($ref, $r['reference']);
        $this->assertSame('Thank you, Jane Cooper', $r['title']);
        $this->assertStringContainsString('Your inquiry about Everest Base Camp Trek - 14 Days has been sent', $r['message']);

        [$admin, $user] = EmailLog::orderBy('id')->get()->all();
        $this->assertSame('Inquiry for Everest Base Camp Trek - 14 Days Ref: '.$ref, $admin->subject);
        $this->assertSame('jane.cooper@example.com', $admin->reply_to);
        foreach (['Dear Administrator,', 'quick inquiry for <strong>Everest Base Camp Trek - 14 Days</strong>', $ref, 'ipinfo.io/', 'Two of us, March 2027', 'Sujan (Mr.): +977 9851233710', 'Rupesh (Mr.): +977 9802364963', 'Prem (Mr.): +977 9851102225'] as $needle) {
            $this->assertStringContainsString($needle, $admin->body_html);
        }
        $this->assertStringNotContainsString('View entry', $admin->body_html);
        $this->assertStringNotContainsString('notification-only', $admin->body_html);
        $this->assertStringNotContainsString('https://example.com/page/', $admin->body_html);   // the page address is not shown as an answer

        $this->assertSame('Thank you for your inquiry about Everest Base Camp Trek - 14 Days Ref: '.$ref, $user->subject);
        $this->assertSame('jane.cooper@example.com', $user->to_email);
        $this->assertNull($user->reply_to);
        foreach (['notification-only', 'Dear Jane Cooper,', 'Have an adventurous day!', 'Sales and Operations Team', 'These are the details you submitted to us.', $ref, 'Two of us, March 2027'] as $needle) {
            $this->assertStringContainsString($needle, $user->body_html);
        }
        $this->assertStringNotContainsString('ipinfo.io', $user->body_html);   // the traveller never sees the IP
    }

    public function test_the_contact_form(): void
    {
        $r = $this->send('contact', ['full_name' => 'Marco Bianchi', 'country' => 'Italy', 'phone' => '+39 347 555 0188', 'email' => 'marco@example.com', 'how_found' => 'Google Search', 'message' => 'Do you help with the Bhutan visa?']);
        $ref = 'ATH-'.FormSubmission::first()->id;

        $this->assertSame('Message sent', $r['title']);
        $this->assertSame($ref, $r['reference']);
        [$admin, $user] = EmailLog::orderBy('id')->get()->all();
        $this->assertSame('Contact inquiry Ref: '.$ref, $admin->subject);
        $this->assertStringContainsString('Contact us</strong> page', $admin->body_html);
        $this->assertStringContainsString('Do you help with the Bhutan visa?', $admin->body_html);
        $this->assertSame('Thank you for contacting Ace the Himalaya Ref: '.$ref, $user->subject);
        $this->assertStringContainsString('Dear Marco Bianchi,', $user->body_html);
        $this->assertStringContainsString('notification-only', $user->body_html);
    }

    public function test_the_private_trip_form(): void
    {
        $r = $this->send('private-trip', ['departure_date' => now()->addMonths(6)->toDateString(), 'full_name' => 'Aiko Tanaka', 'email' => 'aiko@example.com', 'phone' => '+81 90 5550 1234', 'travellers' => '4', 'nationality' => 'Japan', 'how_found' => 'Google Search', 'comments' => 'A family of four.'],
            ['trip_title' => 'Manaslu Circuit Trek', 'trip_slug' => 'manaslu-circuit-trek']);
        $ref = 'ATH-'.FormSubmission::first()->id;

        $this->assertSame('Request received', $r['title']);
        $this->assertStringContainsString('private trip request for Manaslu Circuit Trek', $r['message']);
        [$admin, $user] = EmailLog::orderBy('id')->get()->all();
        $this->assertSame('Private trip inquiry for Manaslu Circuit Trek Ref: '.$ref, $admin->subject);
        $this->assertStringContainsString('A family of four.', $admin->body_html);
        $this->assertSame('Thank you for your private trip inquiry about Manaslu Circuit Trek Ref: '.$ref, $user->subject);
        $this->assertStringContainsString('Your pre-booking information for a private trip has been successfully submitted', $user->body_html);
        $this->assertStringContainsString('We look forward to assisting you with your booking', $user->body_html);
        $this->assertStringNotContainsString('Have an adventurous day!', $user->body_html);
    }
}
