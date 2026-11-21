<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Support\IconRegistry;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Book with confidence" (designed in docs/mockups/book-with-confidence.html): the title and introduction, the promises as
 * cards, the frequently asked questions (with "Expand all") and "Why travel with us?". A field left empty shows the text in DEFAULTS.
 */
class BookWithConfidenceTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Book with Confidence',
        'faq_heading' => 'Frequently Asked Questions',
        'why_heading' => 'Why travel with us?',
    ];

    public static function label(): string
    {
        return 'Book with confidence';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $icons = fn () => Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon')
            ->helperText('From Website > Icons. The "Why" set has the illustrated ones.');

        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Cover picture (optional)')->columnSpanFull()
                    ->helperText('Shown beside the title and introduction, on the right, like the pictures of the destination pages (3:2, for example 1200 × 800 px). On a phone it comes above the title. Leave empty for no picture.'),
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder($d['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Introduction')->rows(5)->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('The promises')->description('Shown as cards, three across on a laptop.')->collapsible()->schema([
                Repeater::make('sections.promises')->hiddenLabel()->addActionLabel('Add a promise')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(120)->columnSpanFull(),
                        $icons()->label('Icon')->columnSpanFull(),
                        Textarea::make('text')->label('Text')->rows(4)->required()->columnSpanFull(),
                    ]),
            ])->columnSpanFull(),

            Section::make('Frequently asked questions')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.faq_show')->label('Show this section')->default(true)->columnSpanFull(),
                TextInput::make('sections.faq_heading')->label('Heading')->placeholder($d['faq_heading'])->columnSpanFull(),
                Repeater::make('sections.faqs')->label('Questions')->addActionLabel('Add a question')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                    ->schema([TextInput::make('question')->required()->columnSpanFull(), Textarea::make('answer')->rows(3)->required()->columnSpanFull()]),
            ])->columnSpanFull(),

            Section::make('Why travel with us?')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.why_show')->label('Show this section')->default(true)->columnSpanFull(),
                TextInput::make('sections.why_heading')->label('Heading')->placeholder($d['why_heading'])->columnSpanFull(),
                Repeater::make('sections.reasons')->label('Reasons')->addActionLabel('Add a reason')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(120)->columnSpanFull(),
                        $icons()->label('Icon')->columnSpanFull(),
                        Textarea::make('text')->label('Text')->rows(4)->required()->columnSpanFull(),
                        TextInput::make('link_label')->label('Link: text (optional)'), TextInput::make('link_url')->label('Link: address')->placeholder('/about-us/'),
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
        $id = $s['banner_media_id'] ?? 0;
        $id = is_array($id) ? ($id[0] ?? 0) : $id;
        $m = $id ? Media::find($id) : null;
        $keep = fn ($rows, array $need) => collect((array) $rows)->filter(fn ($r) => collect($need)->every(fn ($k) => filled($r[$k] ?? null)))->values()->all();

        return [
            'banner' => $m ? ['url' => $m->url, 'alt' => $m->alt ?: '', 'width' => $m->width, 'height' => $m->height] : null,
            'promises' => collect($keep($s['promises'] ?? [], ['title', 'text']))->map(fn ($r) => ['icon' => $r['icon'] ?? null, 'title' => $r['title'], 'text' => $r['text']])->all(),
            'faqs' => collect($keep($s['faqs'] ?? [], ['question', 'answer']))->map(fn ($r) => ['question' => $r['question'], 'answer' => $r['answer']])->all(),
            'reasons' => collect($keep($s['reasons'] ?? [], ['title', 'text']))->map(fn ($r) => ['icon' => $r['icon'] ?? null, 'title' => $r['title'], 'text' => $r['text'], 'link_label' => $r['link_label'] ?? null, 'link_url' => $r['link_url'] ?? null])->all(),
        ];
    }
}
