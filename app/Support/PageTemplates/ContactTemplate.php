<?php

namespace App\Support\PageTemplates;

use App\Models\Form;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Contact us" (designed in docs/mockups/contact.html): a map banner, the quick ways to reach us, the message form, the head
 * office and the Ace experts. The phone numbers, e-mail, address, opening hours, SOS numbers and the experts are NOT entered
 * here: they come from Site settings (the same ones the footer uses). The form is chosen from Forms.
 */
class ContactTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Talk to a local Himalayan expert',
        'lead' => 'Questions about a trip, dates or a booking? Reach the Ace team in Kathmandu and around the world, the way that suits you.',
        'quick_heading' => 'Choose how you would like to reach us',
        'whatsapp_title' => 'Chat on WhatsApp',
        'whatsapp_text' => 'The fastest way to get an answer. Message us any time and we reply as soon as the office is open.',
        'call_title' => 'Call the office',
        'call_text' => 'Speak to our Kathmandu office during opening hours.',
        'email_title' => 'Email our sales team',
        'email_text' => 'We reply within one business day.',
        'book_title' => 'Book a free call',
        'book_text' => 'Pick a time that suits you and a trip expert will call you.',
        'form_slug' => 'contact',
        'form_heading' => 'Or send us a message',
        'form_lead' => 'Tell us a little about your plans. A trip expert will reply within one business day.',
        'office_heading' => 'Head office, Kathmandu',
        'sos_heading' => 'On a trip and need urgent help?',
        'sos_text' => 'Our emergency line is staffed 24 hours a day, 7 days a week.',
        'reps_heading' => 'Speak with your nearest representative',
        'reps_lead' => 'Prefer to talk in your own time zone? Our worldwide team is a message away.',
        'faq_heading' => 'Common questions',
    ];

    public static function label(): string
    {
        return 'Contact us';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $h = fn (string $name, string $label) => TextInput::make("sections.$name")->label($label)->placeholder($d[$name] ?? null);
        $t = fn (string $name, string $label, int $rows = 2) => Textarea::make("sections.$name")->label($label)->rows($rows)->placeholder($d[$name] ?? null);

        return [
            Placeholder::make('contact_note')->label('')->columnSpanFull()
                ->content('Phone numbers, e-mail, address, opening hours, SOS numbers and the Ace experts shown on this page come from Site settings. Change them there; nothing has to be typed again here.'),

            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                $h('heading', 'Title (H1)')->columnSpanFull(), $t('lead', 'Intro text')->columnSpanFull(),
                Toggle::make('sections.map_show')->label('Show the map banner')->default(true),
                TextInput::make('sections.map_query')->label('Place on the map')->placeholder('Leave empty to use the head office address from Site settings')->helperText('For example "Ace the Himalaya, Thamel, Kathmandu". Search for it on Google Maps to check the pin.'),
            ])->columnSpanFull(),

            Section::make('Ways to reach us')->columns(2)->collapsible()->collapsed()->schema([
                $h('quick_heading', 'Heading')->columnSpanFull(),
                $h('whatsapp_title', 'WhatsApp: title'), $t('whatsapp_text', 'WhatsApp: text'),
                $h('call_title', 'Call: title'), $t('call_text', 'Call: text'),
                $h('email_title', 'E-mail: title'), $t('email_text', 'E-mail: text'),
                $h('book_title', 'Book a call: title'), $t('book_text', 'Book a call: text'),
                TextInput::make('sections.book_url')->label('Book a call: link')->url()->placeholder('https://calendly.com/...')->helperText('The card is hidden while this is empty.')->columnSpanFull(),
                Placeholder::make('quick_note')->label('')->columnSpanFull()->content('The WhatsApp number is the first Ace expert that has WhatsApp on; the phone and e-mail are the head office ones from Site settings. A card without its number is left out.'),
            ])->columnSpanFull(),

            Section::make('Message form')->columns(2)->collapsible()->collapsed()->schema([
                Select::make('sections.form_slug')->label('Form')->options(fn () => Form::query()->orderBy('name')->pluck('name', 'slug')->all())->placeholder('Contact form (contact)')->searchable()
                    ->helperText('The fields, emails and spam checks are edited in Forms.'),
                $h('form_heading', 'Heading'), $t('form_lead', 'Text under the heading')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Head office and emergency')->columns(2)->collapsible()->collapsed()->schema([
                $h('office_heading', 'Head office: heading'), $h('sos_heading', 'Emergency: heading'),
                $t('sos_text', 'Emergency: text')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Representatives')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.reps_show')->label('Show this section')->default(true)->columnSpanFull(),
                $h('reps_heading', 'Heading'), $t('reps_lead', 'Text under the heading'),
                Placeholder::make('reps_note')->label('')->columnSpanFull()->content('Shows the Ace experts of Site settings, with their photo, country and number.'),
            ])->columnSpanFull(),

            Section::make('Common questions')->collapsible()->collapsed()->schema([
                Toggle::make('sections.faq_show')->label('Show this section')->default(true),
                $h('faq_heading', 'Heading'),
                Repeater::make('sections.faqs')->label('Questions')->addActionLabel('Add a question')->reorderable()->defaultItems(0)->maxItems(20)
                    ->itemLabel(fn (array $state) => $state['question'] ?? null)->schema([TextInput::make('question')->required(), Textarea::make('answer')->rows(3)->required()]),
            ])->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }
}
