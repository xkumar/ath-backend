<?php

namespace App\Support\PageTemplates;

use App\Models\Form;
use App\Models\Page;
use App\Support\IconRegistry;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Newsletter" (designed in docs/mockups/newsletter.html): a large card with the headline and a sign-up form (name, email and the
 * interests to pick), then "What you will get". The sign-ups go to Forms > Newsletter sign-up (the same form as the band in the
 * footer); the interests are the options of its "What are you interested in?" field. A field left empty shows the text in DEFAULTS.
 */
class NewsletterTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'eyebrow' => 'Ace the Himalaya newsletter',
        'heading' => 'Your next Himalayan adventure starts in your inbox',
        'lead' => 'Trek guides from our local guides, first notice of new departures and our seasonal offers, sent when there is something worth sharing.',
        'card_title' => 'Join the list',
        'card_sub' => 'Free, and you can leave any time.',
        'interests_label' => 'What are you interested in?',
        'note' => 'By subscribing you agree to receive emails from Ace the Himalaya. Unsubscribe at any time.',
        'note_link_label' => 'Privacy policy',
        'note_link_url' => '/privacy-policy/',
        'gets_heading' => 'What you will get',
        'gets_lead' => 'Four good reasons to join the list.',
    ];

    public static function label(): string
    {
        return 'Newsletter';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $h = fn (string $name, string $label) => TextInput::make("sections.$name")->label($label)->placeholder($d[$name] ?? null);
        $icons = fn () => Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon');

        return [
            Placeholder::make('newsletter_note')->label('')->columnSpanFull()
                ->content('The sign-ups are saved in Forms > Newsletter sign-up (Entries). The interests people can pick are the options of the form\'s "What are you interested in?" field; the thank-you message and the button text are in the form too.'),

            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.hero_media_id')->label('Picture behind the card')->columnSpanFull()
                    ->helperText('A wide photo, darkened behind the text (for example 1600 × 900 px). Leave empty for a plain dark card.'),
                $h('eyebrow', 'Small tag above the title'), $h('heading', 'Title (H1)'),
                Textarea::make('sections.lead')->label('Intro text')->rows(3)->placeholder($d['lead'])->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Sign-up card')->columns(2)->collapsible()->collapsed()->schema([
                \Filament\Forms\Components\Select::make('sections.form_slug')->label('Form')->options(fn () => Form::query()->orderBy('name')->pluck('name', 'slug')->all())->placeholder('Newsletter sign-up (newsletter)')->searchable()->columnSpanFull()
                    ->helperText('The fields, the button text, the thank-you message and the spam checks are edited in Forms.'),
                $h('card_title', 'Card title'), $h('card_sub', 'Line under the title'), $h('interests_label', 'Question above the interests'),
                Textarea::make('sections.note')->label('Note under the button')->rows(2)->placeholder($d['note']),
                $h('note_link_label', 'Note link: text'), $h('note_link_url', 'Note link: address'),
            ])->columnSpanFull(),

            Section::make('What you will get')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.gets_show')->label('Show this section')->default(true)->columnSpanFull(),
                $h('gets_heading', 'Heading'), $h('gets_lead', 'Line under the heading'),
                Repeater::make('sections.gets')->label('Cards')->addActionLabel('Add a card')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()->maxItems(8)
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(100)->columnSpanFull(),
                        $icons()->label('Icon')->columnSpanFull(),
                        Textarea::make('text')->label('Text')->rows(3)->required()->columnSpanFull(),
                    ]),
            ])->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $s = (array) ($page->sections ?? []);
        $id = $s['hero_media_id'] ?? 0;
        $id = is_array($id) ? ($id['id'] ?? $id[0] ?? 0) : $id;
        $m = $id ? Media::find($id) : null;

        return [
            'hero' => $m ? ['url' => $m->url, 'alt' => '', 'width' => $m->width, 'height' => $m->height] : null,
            'gets' => collect($s['gets'] ?? [])->filter(fn ($g) => filled($g['title'] ?? null) && filled($g['text'] ?? null))->map(fn ($g) => ['icon' => $g['icon'] ?? null, 'title' => $g['title'], 'text' => $g['text']])->values()->all(),
        ];
    }
}
