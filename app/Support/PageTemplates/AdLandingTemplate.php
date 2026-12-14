<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Models\Review;
use App\Models\Trip;
use App\Support\IconRegistry;
use App\Support\PostBody;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Ad landing page" (designed in docs/mockups/ebc-trek-ad.html): the page an advert sends people to. It has its own short header
 * and footer (not the site's menus): a title band with the price and "Inquire now", the chat, reviews, and a Call / WhatsApp bar on
 * phones. Everything except the logo is edited here. The trip chosen at the top gives the title, price
 * and the trip name of the inquiry form, so none of that is typed twice.
 */
class AdLandingTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'trip' => 'everest-base-camp-trek',
        'nav' => [['label' => 'Home', 'url' => '/'], ['label' => 'About us', 'url' => '/about-us/'], ['label' => 'Contact us', 'url' => '/contact-us/']],
        'phone' => '+977 9851233710',
        'facts' => [['icon' => 'hero-summit', 'text' => '19 years+ experience'], ['icon' => 'hero-review', 'text' => '3600+ TripAdvisor reviews'], ['icon' => 'hero-tag', 'text' => 'Best price guaranteed']],
        'price_label' => 'From',
        'button_label' => 'Inquire now',
        'chat_show' => true,
        'chat_id' => 'ZdMKTd-0oSmp6BpYzeMZn',
        'chat_name' => 'Ace the Himalaya',
        'chat_status' => 'Available now',
        'chat_greeting' => 'Hi! You are asking about the 14 Days Everest Base Camp Trek.',
        'chat_questions' => ['What is included in the price?', 'How hard is the trek?', 'When is the best time to go?', 'Show me the 14 day itinerary'],
        'chat_placeholder' => 'Ask about this trek',
        'chat_disclaimer' => 'I am an AI assistant and can make mistakes. Please verify critical details with our team.',
        'chat_new' => 'Start a new chat',
        'chat_end' => 'End chat',
        'legal' => '<p>Read Ace the Himalaya\'s <a href="/privacy-policy/">Privacy Policy</a> and <a href="/terms-and-conditions/">Terms &amp; Conditions</a></p>',
        'reviews_show' => true,
        'rank_text' => 'Ranked #1 of 2707 Outdoor Activities in Kathmandu',
        'reviews_link_label' => 'Read all our reviews',
        'reviews_link_url' => '/reviews/',
        'footer_links' => [['label' => 'Home', 'url' => '/'], ['label' => 'Contact Us', 'url' => '/contact-us/'], ['label' => 'Terms & Conditions', 'url' => '/terms-and-conditions/'], ['label' => 'Privacy Policy', 'url' => '/privacy-policy/'], ['label' => 'Cookie Policy', 'url' => '/cookie-policy/']],
        'footer_phone' => '+977 1 4523719, 4523720',
        'footer_email' => 'info@acethehimalaya.com',
        'bar_show' => true,
        'call_label' => 'Call',
        'call_number' => '+977 9851233710',
        'whatsapp_label' => 'WhatsApp',
        'whatsapp_number' => '+977 9851233710',
    ];

    public static function label(): string
    {
        return 'Ad landing page (chat and inquiry)';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $h = fn (string $name, string $label) => TextInput::make("sections.$name")->label($label)->placeholder($d[$name] ?? null);
        $on = fn (string $name, string $label) => Toggle::make("sections.$name")->label($label)->default($d[$name])->columnSpanFull();
        $links = fn (string $name, string $label) => Repeater::make("sections.$name")->label($label)->default($d[$name])->addActionLabel('Add a link')->reorderable()->columns(2)->columnSpanFull()->maxItems(8)
            ->schema([TextInput::make('label')->required()->maxLength(60), TextInput::make('url')->label('Link')->required()->maxLength(500)]);
        $group = fn (string $title, array $fields, bool $open = false) => Section::make($title)->columns(2)->columnSpanFull()->collapsible()->collapsed(! $open)->schema($fields);

        return [
            Placeholder::make('ad_note')->label('')->columnSpanFull()
                ->content('Leave a text box empty to use the wording shown in grey. The logo is the only thing that cannot be changed here. Adverts usually should not show in Google: switch on "Hide from search engines" under Search engines below.'),

            $group('Trip', [
                Select::make('sections.trip')->label('Trip this page advertises')->options(fn () => Trip::published()->orderBy('title')->pluck('title', 'slug')->all())->searchable()->default($d['trip'])->columnSpanFull()
                    ->helperText('Gives the price, the title and the trip name in the inquiry form.'),
            ], true),

            $group('Header', [$links('nav', 'Menu links'), $h('phone', 'Phone button')]),

            $group('Title band', [
                TextInput::make('sections.heading')->label('Title')->placeholder('Empty: the trip name and number of days')->columnSpanFull(),
                Repeater::make('sections.facts')->label('Points under the title')->default($d['facts'])->addActionLabel('Add a point')->reorderable()->columns(2)->columnSpanFull()->maxItems(4)
                    ->schema([
                        Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon'),
                        TextInput::make('text')->required()->maxLength(80),
                    ]),
                $h('price_label', 'Word before the price'),
                TextInput::make('sections.price')->label('Price')->placeholder('Empty: the "from" price of the trip')->maxLength(40)->helperText('For example "USD 1,500".'),
                $h('button_label', 'Inquiry button'),
            ], true),

            $group('Chat', [
                $on('chat_show', 'Show the chat'),
                $h('chat_name', 'Name at the top'), $h('chat_status', 'Status next to the green dot'),
                Textarea::make('sections.chat_greeting')->label('Greeting')->rows(2)->placeholder($d['chat_greeting'])->columnSpanFull(),
                Repeater::make('sections.chat_questions')->label('Suggested questions')->default($d['chat_questions'])->addActionLabel('Add a question')->reorderable()->maxItems(6)->columnSpanFull()
                    ->simple(TextInput::make('text')->required()->maxLength(120)),
                $h('chat_placeholder', 'Hint in the typing box'), $h('chat_disclaimer', 'Line under the typing box'),
                $h('chat_new', 'Menu: new chat'), $h('chat_end', 'Menu: end chat'),
                $h('chat_id', 'Chatbase bot ID')->columnSpanFull()->alphaDash()->maxLength(60)->helperText('Colours of the message bubbles and buttons are set in the Chatbase dashboard.'),
                RichEditor::make('sections.legal')->label('Line under the chat')->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->columnSpanFull(),
            ]),

            $group('Reviews', [
                $on('reviews_show', 'Show the reviews'), $h('rank_text', 'Line next to the Tripadvisor logo')->columnSpanFull(),
                Select::make('sections.review_ids')->label('Reviews to show')->multiple()->maxItems(6)->searchable()->columnSpanFull()
                    ->options(fn () => Review::query()->orderByDesc('is_featured')->orderByDesc('reviewed_at')->limit(100)->get()->mapWithKeys(fn ($r) => [$r->id => self::reviewLabel($r)])->all())
                    ->getSearchResultsUsing(fn (string $search) => Review::query()->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%"))->limit(30)->get()->mapWithKeys(fn ($r) => [$r->id => self::reviewLabel($r)])->all())
                    ->getOptionLabelsUsing(fn (array $values) => Review::whereIn('id', $values)->get()->mapWithKeys(fn ($r) => [$r->id => self::reviewLabel($r)])->all())
                    ->helperText('Empty: three reviews of this trip. The reviews are edited under Reviews & Trust > Reviews.'),
                $h('reviews_link_label', 'Link under the reviews: text'), $h('reviews_link_url', 'Link under the reviews: address'),
            ]),

            $group('Footer', [$links('footer_links', 'Footer links'), $h('footer_phone', 'Phone'), $h('footer_email', 'Email')]),

            $group('Bottom bar on phones', [
                $on('bar_show', 'Show the bar'),
                $h('call_label', 'Call button'), $h('call_number', 'Number to call'),
                $h('whatsapp_label', 'WhatsApp button'), $h('whatsapp_number', 'WhatsApp number'),
            ]),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $s = $page->sections ?? [];
        $slug = ($s['trip'] ?? null) ?: self::DEFAULTS['trip'];
        $trip = Trip::published()->where('slug', $slug)->first();
        $clean = fn ($html) => trim(strip_tags((string) $html)) === '' ? null : PostBody::prepare((string) $html)['html'];

        return [
            'trip' => $trip?->slug,
            'legal' => $clean(($s['legal'] ?? null) ?: self::DEFAULTS['legal']),
            'reviews' => self::reviews((array) ($s['review_ids'] ?? []), $trip),
        ];
    }

    private static function reviewLabel(Review $r): string
    {
        return $r->name.($r->title ? ' · '.$r->title : '');
    }

    /** The chosen reviews in the chosen order; with none chosen, three of the trip's own, else three of any. */
    private static function reviews(array $ids, ?Trip $trip): array
    {
        $hidden = Review::hiddenSources();
        $base = fn () => Review::query()->when($hidden, fn ($q) => $q->whereNotIn('source', $hidden))->whereNotNull('body')->where('body', '!=', '');
        $best = fn ($q) => $q->orderByDesc('is_featured')->orderByDesc('reviewed_at')->orderByDesc('id')->limit(3)->get();

        if ($ids) {
            $order = array_flip(array_map('intval', $ids));
            $rows = $base()->whereIn('id', array_keys($order))->get()->sortBy(fn ($r) => $order[$r->id]);
        } else {
            $rows = $trip ? $best($base()->whereHas('trips', fn ($q) => $q->where('trips.id', $trip->id))) : collect();
            if ($rows->isEmpty()) {
                $rows = $best($base());
            }
        }
        $names = ['tripadvisor' => 'Tripadvisor', 'google' => 'Google', 'trustpilot' => 'Trustpilot', 'exped' => 'Exped Review'];

        return $rows->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'rating' => max(1, min(5, (int) $r->rating)), 'title' => $r->title ?: null,
            'body' => trim(html_entity_decode(strip_tags((string) $r->body))), 'source' => $names[$r->source] ?? null,
        ])->values()->all();
    }
}
