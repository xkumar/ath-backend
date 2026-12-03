<?php

namespace Tests\Feature;

use App\Filament\Resources\EmailLogs\Pages\ManageEmailLogs;
use App\Filament\Resources\Forms\Pages\EditForm;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Filament\Resources\Forms\RelationManagers\NotificationsRelationManager;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Filament\Resources\FormSubmissions\Pages\ViewFormSubmission;
use App\Filament\Resources\FormSubmissions\RelationManagers\EmailLogsRelationManager;
use App\Filament\Widgets\FormStats;
use App\Filament\Widgets\LatestEntries;
use App\Forms\SpamGuard;
use App\Models\EmailLog;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class FormAdminTest extends TestCase
{
    use RefreshDatabase;

    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->form = Form::where('slug', 'trip-inquiry')->first();
    }

    private function enter(string $email = 'anna@example.com', array $extra = []): FormSubmission
    {
        $token = SpamGuard::issueToken($this->form);
        $this->travel(10)->seconds();
        $this->postJson('/api/forms/trip-inquiry/submit', $extra + ['_t' => $token, 'cf-turnstile-response' => 'ok',
            'context' => ['trip_title' => 'Everest Base Camp Trek - 14 Days', 'trip_slug' => 'everest-base-camp-trek', 'page_url' => 'https://x.test/'],
            'data' => ['full_name' => 'Anna Berg', 'nationality' => 'Germany', 'phone' => '+49 170 1234567', 'email' => $email, 'how_found' => 'Google Search', 'message' => 'Hello, question about November.'],
        ])->assertOk();

        return FormSubmission::latest('id')->first();
    }

    public function test_forms_entries_email_log_and_dashboard_screens_open(): void
    {
        $entry = $this->enter();
        Livewire::test(ListForms::class)->assertSuccessful()->assertCanSeeTableRecords([$this->form]);
        Livewire::test(EditForm::class, ['record' => $this->form->id])->assertSuccessful();
        Livewire::test(ListFormSubmissions::class)->assertSuccessful()->assertCanSeeTableRecords([$entry]);
        Livewire::test(ManageEmailLogs::class)->assertSuccessful()->assertCanSeeTableRecords(EmailLog::all());
        Livewire::test(FormStats::class)->assertSuccessful()->assertSee('Unread entries');
        Livewire::test(LatestEntries::class)->assertSuccessful()->assertSee('Anna Berg');
    }

    public function test_editing_the_form_changes_the_labels_and_keeps_the_choices(): void
    {
        $edit = Livewire::test(EditForm::class, ['record' => $this->form->id]);
        // the fields as the screen holds them (the choices as one text, a line each)
        $fields = collect($edit->get('data.fields'))->map(fn ($f) => $f['name'] === 'phone' ? array_merge($f, ['label' => 'WhatsApp number', 'placeholder' => 'WhatsApp number']) : $f)->all();

        $edit->fillForm(['fields' => $fields, 'settings.submit_label' => 'Send inquiry'])
            ->call('save')->assertHasNoFormErrors();

        $api = $this->getJson('/api/forms/trip-inquiry')->json('data');
        $this->assertSame('WhatsApp number', collect($api['fields'])->firstWhere('name', 'phone')['label']);
        $this->assertSame('Send inquiry', $api['settings']['submit_label']);
        $this->assertCount(21, collect($api['fields'])->firstWhere('name', 'how_found')['options']);   // the choices survived the editor
        $this->assertEquals(['value' => 'Others', 'label' => 'Others'], collect(collect($api['fields'])->firstWhere('name', 'how_found')['options'])->firstWhere('value', 'Others'));
    }

    public function test_opening_an_entry_marks_it_read_and_it_can_be_moved_to_spam_and_back(): void
    {
        $entry = $this->enter();
        $this->assertFalse($entry->is_read);

        Livewire::test(ViewFormSubmission::class, ['record' => $entry->id])->assertSuccessful()->assertSee('Anna Berg')->assertSee('Message')
            ->callAction('spam')->assertHasNoActionErrors();
        $entry->refresh();
        $this->assertTrue($entry->is_read);
        $this->assertTrue($entry->is_spam);

        Livewire::test(ViewFormSubmission::class, ['record' => $entry->id])->callAction('spam');
        $this->assertFalse($entry->refresh()->is_spam);
    }

    public function test_the_entries_list_has_inbox_unread_and_spam_tabs_and_exports_csv(): void
    {
        $good = $this->enter('a@example.com');
        $spam = $this->enter('b@example.com', ['website_url' => 'http://spam']);

        Livewire::test(ListFormSubmissions::class)->assertCanSeeTableRecords([$good])->assertCanNotSeeTableRecords([$spam])
            ->set('activeTab', 'spam')->assertCanSeeTableRecords([$spam])->assertCanNotSeeTableRecords([$good])
            ->callAction('export')->assertFileDownloaded();
    }

    public function test_every_sent_email_is_in_the_log_and_can_be_resent(): void
    {
        $entry = $this->enter();
        $log = $entry->emailLogs()->where('to_email', 'anna@example.com')->first();
        $this->assertSame('sent', $log->status);
        $this->assertSame(1, $log->attempts);

        Livewire::test(EmailLogsRelationManager::class, ['ownerRecord' => $entry, 'pageClass' => ViewFormSubmission::class])
            ->assertSuccessful()->assertCanSeeTableRecords($entry->emailLogs)->callTableAction('resend', $log)->assertHasNoTableActionErrors();
        $this->assertSame(2, $log->refresh()->attempts);

        Livewire::test(ManageEmailLogs::class)->assertTableActionExists('view')->assertTableActionExists('resend')->mountTableAction('view', $log)->assertSuccessful();
        $this->assertStringContainsString('Dear Anna Berg', $log->body_html);      // the stored copy is what the preview shows
    }

    public function test_notifications_can_be_added_and_switched_off(): void
    {
        Livewire::test(NotificationsRelationManager::class, ['ownerRecord' => $this->form, 'pageClass' => EditForm::class])
            ->assertCanSeeTableRecords($this->form->notifications)
            ->callTableAction('create', data: ['name' => 'Sales copy', 'type' => 'admin', 'to' => 'sales@example.com, {admin_email}', 'subject' => 'Inquiry {full_name}', 'message' => '<p>{all_fields}</p>', 'is_active' => true])
            ->assertHasNoTableActionErrors();
        $this->assertSame(3, $this->form->notifications()->count());

        $this->form->notifications()->update(['is_active' => false]);
        $this->enter('c@example.com');
        $this->assertSame(0, EmailLog::count());      // all notifications off: entry saved, nothing sent

        $this->form->notifications()->where('name', 'Sales copy')->update(['is_active' => true]);
        $this->enter('d@example.com');
        $this->assertEqualsCanonicalizing(['sales@example.com', 'marketing@acethehimalaya.com'], EmailLog::pluck('to_email')->all());   // two recipients in one notification
    }
}
