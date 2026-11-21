<?php

namespace Database\Seeders;

use App\Forms\DefaultMessages;
use App\Models\Form;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** The trip inquiry form: same fields as the current website's "Make An Inquiry" form. Editable in Forms. */
class FormSeeder extends Seeder
{
    public function run(): void
    {
        $opts = json_decode(file_get_contents(database_path('seeders/inquiry_options.json')), true);
        $list = fn (array $items) => array_map(fn ($v) => ['value' => $v, 'label' => $v], $items);

        $form = Form::firstOrCreate(['slug' => 'trip-inquiry'], [
            'name' => 'Trip inquiry',
            'description' => 'The "Inquire now" form on every trip page.',
            'is_active' => true,
            'fields' => [
                ['id' => 'f1', 'name' => 'full_name', 'label' => 'Full Name', 'type' => 'text', 'required' => true, 'placeholder' => 'Full Name', 'width' => 'half', 'role' => 'name'],
                ['id' => 'f2', 'name' => 'nationality', 'label' => 'Nationality', 'type' => 'country', 'required' => true, 'placeholder' => 'Select your country', 'width' => 'half', 'role' => 'country'],
                ['id' => 'f3', 'name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'placeholder' => 'Phone Number', 'width' => 'half', 'role' => 'phone'],
                ['id' => 'f4', 'name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'placeholder' => 'Email Address', 'width' => 'half', 'role' => 'email'],
                ['id' => 'f5', 'name' => 'how_found', 'label' => 'How did you find Ace the Himalaya?', 'type' => 'select', 'required' => true, 'placeholder' => 'How did you find Ace the Himalaya?', 'width' => 'full', 'options' => $list($opts['how'])],
                ['id' => 'f6', 'name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'placeholder' => 'Message', 'width' => 'full'],
                ['id' => 'f7', 'name' => 'trip', 'label' => 'Trip', 'type' => 'hidden', 'prefill' => 'trip_title'],
                ['id' => 'f8', 'name' => 'trip_page', 'label' => 'Page URL', 'type' => 'hidden', 'prefill' => 'page_url'],
            ],
            'settings' => [
                'submit_label' => 'Submit', 'success_title' => 'Thank you',
                'success_message' => 'Thanks for your inquiry. A member of our team will reply within 24 hours.',
                'turnstile' => true, 'time_check' => true, 'min_seconds' => 4, 'max_links' => 2, 'blocked_words' => '',
            ],
        ]);

        if (! $form->notifications()->exists()) {
            $form->notifications()->createMany([
                [
                    'name' => 'Admin notification', 'type' => 'admin', 'to' => '{admin_email}', 'reply_to' => '{email}', 'sort' => 0,
                    'subject' => 'New inquiry: {trip} from {full_name}',
                    'message' => '<p>A new inquiry was sent from the website.</p>{all_fields}<p style="margin-top:20px"><a href="{entry_url}" style="background:#efbf04;color:#141000;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600">Open the entry in the dashboard</a></p>',
                ],
                [
                    'name' => 'Confirmation to the sender', 'type' => 'confirmation', 'to' => '{email}', 'reply_to' => '{admin_email}', 'sort' => 1,
                    'subject' => 'We received your inquiry about {trip}',
                    'message' => '<p>Hi {full_name},</p><p>Thank you for contacting Ace the Himalaya about <strong>{trip}</strong>. We have received your message and a member of our team will reply within 24 hours.</p><p>This is a copy of what you sent us:</p>{all_fields}<p style="margin-top:20px">Warm regards,<br>The Ace the Himalaya team<br>WhatsApp +977 985 1233710</p>',
                ],
            ]);
            DefaultMessages::apply($form);
        }

        $this->privateTrip($list, $opts);
        $this->contact($list, $opts);
        $this->newsletter();

        Setting::firstOrCreate(['key' => 'staff_notification_email'], ['value' => 'marketing@acethehimalaya.com']);
    }

    /** The newsletter sign-up of the home page. It only fills Forms > Entries: no notifications are set, so nothing is emailed. */
    private function newsletter(): void
    {
        Form::firstOrCreate(['slug' => 'newsletter'], [
            'name' => 'Newsletter sign-up',
            'description' => 'The sign-up box of the footer and the Newsletter page (which also asks for interests). Entries are listed here; no emails are sent.',
            'is_active' => true,
            'fields' => [
                ['id' => 'n1', 'name' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'placeholder' => 'Name', 'width' => 'half', 'role' => 'name'],
                ['id' => 'n2', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'placeholder' => 'Email', 'width' => 'half', 'role' => 'email'],
                ['id' => 'n4', 'name' => 'interests', 'label' => 'What are you interested in?', 'type' => 'checkboxes', 'required' => false, 'width' => 'full',
                    'options' => array_map(fn ($v) => ['value' => $v, 'label' => $v], ['Nepal treks', 'Peak climbing', 'Bhutan', 'Tibet', 'Cultural tours', 'Luxury trips', 'Offers and deals'])],
                ['id' => 'n3', 'name' => 'page', 'label' => 'Page URL', 'type' => 'hidden', 'prefill' => 'page_url'],
            ],
            'settings' => [
                'submit_label' => 'Subscribe', 'success_title' => 'Thank you, {name}!',
                'success_message' => 'You are on the list. We will email you when there is something worth sharing.',
                'turnstile' => false, 'time_check' => true, 'min_seconds' => 2, 'max_links' => 0, 'blocked_words' => '',
            ],
        ]);
    }

    /** The "Private trip" tab on a trip page: a request for a privately guided departure. */
    private function privateTrip(callable $list, array $opts): void
    {
        $form = Form::firstOrCreate(['slug' => 'private-trip'], [
            'name' => 'Private trip request',
            'description' => 'The form in the "Private trip" tab of every trip page.',
            'is_active' => true,
            'fields' => [
                ['id' => 'p1', 'name' => 'departure_date', 'label' => 'Departure date', 'type' => 'date', 'required' => true, 'width' => 'half', 'future_only' => true],
                ['id' => 'p2', 'name' => 'full_name', 'label' => "Lead traveller's full name", 'type' => 'text', 'required' => true, 'placeholder' => 'Full name', 'width' => 'half', 'role' => 'name'],
                ['id' => 'p3', 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'placeholder' => 'Email address', 'width' => 'half', 'role' => 'email'],
                ['id' => 'p4', 'name' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'required' => true, 'placeholder' => 'Phone number', 'width' => 'half', 'role' => 'phone'],
                ['id' => 'p5', 'name' => 'travellers', 'label' => 'No. of travellers', 'type' => 'select', 'required' => true, 'placeholder' => 'Select', 'width' => 'half', 'options' => $list(['2', '3', '4', '5', '6', '7', '8', '9', '10', '11+'])],   // a private trip starts at two travellers
                ['id' => 'p6', 'name' => 'nationality', 'label' => 'Country', 'type' => 'country', 'required' => true, 'placeholder' => 'Select your country', 'width' => 'half', 'role' => 'country'],
                ['id' => 'p7', 'name' => 'how_found', 'label' => 'How did you find Ace the Himalaya?', 'type' => 'select', 'required' => true, 'placeholder' => 'Select', 'width' => 'full', 'options' => $list($opts['how'])],
                ['id' => 'p8', 'name' => 'comments', 'label' => 'Comments', 'type' => 'textarea', 'required' => false, 'placeholder' => 'Tell us about your plans, dates, group and interests', 'width' => 'full'],
                ['id' => 'p9', 'name' => 'trip', 'label' => 'Trip', 'type' => 'hidden', 'prefill' => 'trip_title'],
                ['id' => 'p10', 'name' => 'trip_page', 'label' => 'Page URL', 'type' => 'hidden', 'prefill' => 'page_url'],
            ],
            'settings' => [
                'submit_label' => 'Submit inquiry', 'success_title' => 'Thank you',
                'success_message' => 'Thanks for your private trip request. A member of our team will reply within 24 hours to plan it with you.',
                'turnstile' => true, 'time_check' => true, 'min_seconds' => 4, 'max_links' => 2, 'blocked_words' => '',
            ],
        ]);

        if (! $form->notifications()->exists()) {
            $form->notifications()->createMany([
                [
                    'name' => 'Admin notification', 'type' => 'admin', 'to' => '{admin_email}', 'reply_to' => '{email}', 'sort' => 0,
                    'subject' => 'New private trip request: {trip} from {full_name}',
                    'message' => '<p>A private trip request was sent from the website.</p>{all_fields}<p style="margin-top:20px"><a href="{entry_url}" style="background:#efbf04;color:#141000;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600">Open the entry in the dashboard</a></p>',
                ],
                [
                    'name' => 'Confirmation to the sender', 'type' => 'confirmation', 'to' => '{email}', 'reply_to' => '{admin_email}', 'sort' => 1,
                    'subject' => 'We received your private trip request for {trip}',
                    'message' => '<p>Hi {full_name},</p><p>Thank you for your interest in a private departure of <strong>{trip}</strong>. We have received your request and a member of our team will reply within 24 hours.</p><p>This is a copy of what you sent us:</p>{all_fields}<p style="margin-top:20px">Warm regards,<br>The Ace the Himalaya team<br>WhatsApp +977 985 1233710</p>',
                ],
            ]);
            DefaultMessages::apply($form);
        }
    }

    /** The form of the Contact us page: the same fields as the trip inquiry, with "Country" instead of "Nationality". */
    public function ensureContact(): void
    {
        $opts = json_decode(file_get_contents(database_path('seeders/inquiry_options.json')), true);
        $this->contact(fn (array $items) => array_map(fn ($v) => ['value' => $v, 'label' => $v], $items), $opts);
    }

    private function contact(callable $list, array $opts): void
    {
        $form = Form::firstOrCreate(['slug' => 'contact'], [
            'name' => 'Contact us',
            'description' => 'The message form of the Contact us page.',
            'is_active' => true,
            'fields' => [
                ['id' => 'c1', 'name' => 'full_name', 'label' => 'Full Name', 'type' => 'text', 'required' => true, 'placeholder' => 'Full Name', 'width' => 'half', 'role' => 'name'],
                ['id' => 'c2', 'name' => 'country', 'label' => 'Country', 'type' => 'country', 'required' => true, 'placeholder' => 'Select your country', 'width' => 'half', 'role' => 'country'],
                ['id' => 'c3', 'name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'placeholder' => 'Phone Number', 'width' => 'half', 'role' => 'phone'],
                ['id' => 'c4', 'name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'placeholder' => 'Email Address', 'width' => 'half', 'role' => 'email'],
                ['id' => 'c5', 'name' => 'how_found', 'label' => 'How did you find Ace the Himalaya?', 'type' => 'select', 'required' => true, 'placeholder' => 'How did you find Ace the Himalaya?', 'width' => 'full', 'options' => $list($opts['how'])],
                ['id' => 'c6', 'name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => true, 'placeholder' => 'Tell us your travel dates, group size and anything else we should know.', 'width' => 'full'],
                ['id' => 'c7', 'name' => 'page', 'label' => 'Page URL', 'type' => 'hidden', 'prefill' => 'page_url'],
            ],
            'settings' => [
                'submit_label' => 'Submit', 'success_title' => 'Thank you',
                'success_message' => 'Thanks for your message. A member of our team will reply within one business day.',
                'turnstile' => true, 'time_check' => true, 'min_seconds' => 4, 'max_links' => 2, 'blocked_words' => '',
            ],
        ]);

        if (! $form->notifications()->exists()) {
            $form->notifications()->createMany([
                [
                    'name' => 'Admin notification', 'type' => 'admin', 'to' => '{admin_email}', 'reply_to' => '{email}', 'sort' => 0,
                    'subject' => 'New message from {full_name} (Contact us)',
                    'message' => '<p>A message was sent from the Contact us page.</p>{all_fields}<p style="margin-top:20px"><a href="{entry_url}" style="background:#efbf04;color:#141000;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600">Open the entry</a></p>',
                ],
                [
                    'name' => 'Confirmation to the sender', 'type' => 'confirmation', 'to' => '{email}', 'reply_to' => '{admin_email}', 'sort' => 1,
                    'subject' => 'We received your message',
                    'message' => '<p>Hi {full_name},</p><p>Thank you for contacting Ace the Himalaya. We have received your message and a member of our team will reply within one business day.</p><p>This is a copy of what you sent us:</p>{all_fields}<p style="margin-top:20px">Warm regards,<br>The Ace the Himalaya team</p>',
                ],
            ]);
            DefaultMessages::apply($form);
        }
    }
}
