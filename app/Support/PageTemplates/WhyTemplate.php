<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Support\IconRegistry;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Why Ace?" (designed in docs/mockups/why-ace.html): a heading with a video, then a numbered list of reasons with an index on the left.
 * Each reason has a title, an icon, a rich-text description and, if it needs one, highlighted boxes (rows or columns).
 */
class WhyTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Why Ace?',
        'lead' => 'Reasons why you should choose Ace for your next adventure!',
        'intro' => 'Ace the Himalaya is an idea, that aims to share with the world the passion of travel in the Himalayan region and assist visitors in achieving their desire to create everlasting memories.',
        'cta_title' => 'Plan your trip with a local expert',
        'cta_text' => 'Tell us your dates and interests and we will reply within one business day.',
        'cta_primary_label' => 'Contact us',
        'cta_primary_url' => '/contact-us/',
        'cta_secondary_label' => 'Browse trips',
        'cta_secondary_url' => '/',
    ];

    public static function label(): string
    {
        return 'Why Ace?';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $icons = fn () => Select::make('icon')->options(fn () => IconRegistry::selectOptions())->allowHtml()->native(false)->searchable()->placeholder('No icon');

        return [
            Section::make('Top of the page')->columns(2)->collapsible()->columnSpanFull()->schema([
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder($d['heading'])->columnSpanFull(),
                TextInput::make('sections.lead')->label('Line under the title')->placeholder($d['lead'])->helperText('The number of reasons is put in front of it automatically ("19 reasons why…") when it starts with "Reasons".')->columnSpanFull(),
                Textarea::make('sections.intro')->label('Short text')->rows(3)->placeholder($d['intro'])->columnSpanFull(),
                TextInput::make('sections.video_url')->label('Video (YouTube link)')->placeholder('https://www.youtube.com/watch?v=...')->url()->columnSpanFull()
                    ->helperText('The picture with the play button is taken from YouTube.'),
            ]),

            Section::make('The reasons')->description('They are numbered in this order, and the list on the left of the page follows it. Drag to reorder.')->collapsible()->columnSpanFull()->schema([
                Repeater::make('sections.reasons')->label('')->addActionLabel('Add a reason')->reorderable()->collapsible()->cloneable()->defaultItems(0)->columnSpanFull()->columns(2)
                    ->itemLabel(fn (array $state, $uuid = null) => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(160)->columnSpan(['default' => 2, 'md' => 1]),
                        $icons()->label('Icon')->helperText('From Website > Icons. The "Why" set has the illustrated ones.')->columnSpan(['default' => 2, 'md' => 1]),
                        RichEditor::make('description')->columnSpanFull()->minHeight('10rem')
                            ->toolbarButtons([
                                ['bold', 'italic', 'underline', 'strike', 'link', 'clearFormatting'],
                                ['h3', 'h4'],
                                ['blockquote', 'bulletList', 'orderedList'],
                                ['table'],
                                ['undo', 'redo'],
                            ])
                            ->helperText('Bold, italics, bullet lists, links and tables are all shown on the page.'),
                        CuratorPicker::make('photo_ids')->label('Photos (optional)')->multiple()->columnSpanFull()
                            ->helperText('Shown under the description in a row, like the photos of an itinerary day. Click one on the page to open it large.'),
                        Repeater::make('videos')->label('Videos (optional)')->columnSpanFull()->addActionLabel('Add a video')->reorderable()->defaultItems(0)->maxItems(8)
                            ->helperText('YouTube links. The picture with the play button is taken from YouTube, and the videos show after the photos.')
                            ->table([
                                \Filament\Forms\Components\Repeater\TableColumn::make('YouTube link'),
                                \Filament\Forms\Components\Repeater\TableColumn::make('Title (optional)'),
                            ])
                            ->schema([
                                TextInput::make('url')->placeholder('https://www.youtube.com/watch?v=...')->url()->required(),
                                TextInput::make('title')->maxLength(120),
                            ]),
                        Repeater::make('emphasis')->label('Emphasized boxes (optional)')->columnSpanFull()->addActionLabel('Add a box')->reorderable()->collapsible()->defaultItems(0)->columns(['default' => 1, 'md' => 3])
                            ->itemLabel(fn (array $state) => $state['title'] ?? null)
                            ->helperText('Highlighted boxes under the description. Boxes that follow each other with the same "Show as" sit together: in a row (one under another) or in columns (side by side).')
                            ->schema([
                                TextInput::make('title')->required()->maxLength(160),
                                $icons()->label('Icon'),
                                Select::make('show_as')->label('Show as')->options(['row' => 'Row (one under another)', 'col' => 'Column (side by side)'])->default('col')->required()->native(false),
                                RichEditor::make('description')->columnSpanFull()->minHeight('6rem')
                                    ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']]),
                            ]),
                    ]),
            ]),

            Section::make('Box at the end')->columns(2)->collapsible()->collapsed()->columnSpanFull()->schema([
                Toggle::make('sections.cta_show')->label('Show the box')->default(true)->columnSpanFull(),
                TextInput::make('sections.cta_title')->label('Title')->placeholder($d['cta_title']),
                Textarea::make('sections.cta_text')->label('Text')->rows(2)->placeholder($d['cta_text']),
                TextInput::make('sections.cta_primary_label')->label('Gold button: text')->placeholder($d['cta_primary_label']),
                TextInput::make('sections.cta_primary_url')->label('Gold button: link')->placeholder($d['cta_primary_url']),
                TextInput::make('sections.cta_secondary_label')->label('Outline button: text')->placeholder($d['cta_secondary_label']),
                TextInput::make('sections.cta_secondary_url')->label('Outline button: link')->placeholder($d['cta_secondary_url']),
            ]),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $s = (array) ($page->sections ?? []);
        $one = fn ($id) => is_array($id) ? ($id[0] ?? 0) : ($id ?: 0);
        $yt = fn ($url) => preg_match('~(?:v=|youtu\.be/|embed/|shorts/)([\w-]{6,})~', (string) $url, $mm) ? $mm[1] : null;
        $code = $yt($s['video_url'] ?? '');
        $blank = fn ($html) => trim(strip_tags((string) $html, '<img><table>')) === '';

        $ids = collect($s['reasons'] ?? [])->flatMap(fn ($r) => (array) ($r['photo_ids'] ?? []))->map(fn ($v) => is_array($v) ? ($v['id'] ?? null) : $v)->filter()->unique()->all();
        $media = $ids ? Media::whereIn('id', $ids)->get()->keyBy('id') : collect();
        $photo = fn ($id) => ($x = $media[is_array($id) ? ($id['id'] ?? 0) : $id] ?? null) ? ['url' => $x->url, 'alt' => $x->alt ?: '', 'title' => $x->title ?: null, 'caption' => $x->caption ?: null, 'width' => $x->width, 'height' => $x->height] : null;

        $reasons = collect($s['reasons'] ?? [])->filter(fn ($r) => filled($r['title'] ?? null))->values()->map(function ($r) use ($blank, $photo, $yt) {
            $boxes = collect($r['emphasis'] ?? [])->filter(fn ($b) => filled($b['title'] ?? null))->map(fn ($b) => [
                'icon' => $b['icon'] ?? null, 'title' => $b['title'], 'html' => $blank($b['description'] ?? '') ? '' : (string) $b['description'], 'show_as' => ($b['show_as'] ?? 'col') === 'row' ? 'row' : 'col',
            ])->values();
            // boxes that follow each other and are shown the same way sit together
            $groups = [];
            foreach ($boxes as $b) {
                if ($groups && end($groups)['show_as'] === $b['show_as']) {
                    $groups[array_key_last($groups)]['items'][] = $b;
                } else {
                    $groups[] = ['show_as' => $b['show_as'], 'items' => [$b]];
                }
            }

            return ['title' => $r['title'], 'icon' => $r['icon'] ?? null, 'photos' => collect((array) ($r['photo_ids'] ?? []))->map($photo)->filter()->values()->all(),
                'videos' => collect((array) ($r['videos'] ?? []))->map(fn ($v) => ($c = $yt($v['url'] ?? '')) ? ['code' => $c, 'title' => filled($v['title'] ?? null) ? $v['title'] : null] : null)->filter()->values()->all(), 'html' => $blank($r['description'] ?? '') ? '' : (string) $r['description'], 'groups' => $groups];
        })->all();

        return [
            'video' => $code ? ['code' => $code, 'thumb' => null] : null,
            'reasons' => $reasons,
        ];
    }
}
