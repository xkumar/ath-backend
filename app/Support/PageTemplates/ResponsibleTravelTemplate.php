<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * "Responsible travel" (designed in docs/mockups/responsible-travel.html, the page that was called CSI): the title and
 * introduction, then one card for each programme or policy (picture, title, text). A field left empty shows the text in DEFAULTS.
 */
class ResponsibleTravelTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Responsible Travel',
    ];

    public static function label(): string
    {
        return 'Responsible travel';
    }

    public static function fields(): array
    {
        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Cover picture (optional)')->columnSpanFull()
                    ->helperText('A wide picture across the top of the page, cropped to 3:1 (for example 2400 × 800 px). Leave empty for no cover picture.'),
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Introduction')->rows(4)->columnSpanFull(),
                Textarea::make('sections.text')->label('More text (a blank line starts a new paragraph)')->rows(8)->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Cards')->description('One card for each programme or policy: three across on a laptop, two on a tablet and one on a phone. Drag to change the order.')->collapsible()->schema([
                Repeater::make('sections.cards')->hiddenLabel()->addActionLabel('Add a card')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(160)->columnSpanFull(),
                        CuratorPicker::make('photo')->label('Picture')->extraFieldWrapperAttributes(['class' => 'ath-fit ath-fit--thumb'])->columnSpanFull()
                            ->helperText('Shown above the text, cropped to 3:2 (for example 960 × 640 px).'),
                        Textarea::make('text')->label('Text')->rows(4)->required()->columnSpanFull(),
                        TextInput::make('link_url')->label('Link (optional)')->maxLength(500)->placeholder('/sustainability-policy/ or https://...')->columnSpanFull()
                            ->helperText('When filled, the whole card is a link. An address on this site starts with a slash (for example /contact-us/); an address on another site starts with https:// and opens in a new tab.'),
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
        $one = fn ($v) => is_array($v) ? ($v['id'] ?? $v[0] ?? 0) : ($v ?: 0);
        $cards = collect($s['cards'] ?? [])->filter(fn ($c) => filled($c['title'] ?? null) && filled($c['text'] ?? null))->values();
        $ids = $cards->map(fn ($c) => $one($c['photo'] ?? 0))->push($one($s['banner_media_id'] ?? 0))->filter()->all();
        $media = $ids ? Media::whereIn('id', $ids)->get()->keyBy('id') : collect();
        $img = fn ($id, ?string $alt = null) => ($m = $media[$one($id)] ?? null) ? ['url' => $m->url, 'alt' => $alt ?: ($m->alt ?: ''), 'width' => $m->width, 'height' => $m->height] : null;
        $paras = collect(preg_split('/\R{2,}/', trim((string) ($s['text'] ?? ''))))->map('trim')->filter()->values()->all();

        return [
            'banner' => $img($s['banner_media_id'] ?? null),
            'paragraphs' => $paras,
            'cards' => $cards->map(fn ($c) => [
                'title' => $c['title'], 'text' => $c['text'], 'image' => $img($c['photo'] ?? null, $c['title']),
                'url' => ($u = trim((string) ($c['link_url'] ?? ''))) !== '' && preg_match('~^(/|https?://)~i', $u) ? $u : null,   // only a site address or a web address
            ])->all(),
        ];
    }
}
