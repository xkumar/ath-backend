<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * "Affiliation" (designed in docs/mockups/affiliations.html): the title and introduction, then one card for each
 * organisation Ace is a member of or works with: its logo, its name and a short description. A field left empty shows the text in DEFAULTS.
 */
class AffiliationsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Affiliation',
    ];

    public static function label(): string
    {
        return 'Affiliations';
    }

    public static function fields(): array
    {
        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Cover picture (optional)')->columnSpanFull()
                    ->helperText('Shown beside the title and introduction, on the right, like the pictures of the destination pages (3:2, for example 1200 × 800 px). On a phone it comes above the title. Leave empty for no picture.'),
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Introduction')->rows(5)->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Organisations')->description('One card each, two across on a laptop. Drag to change the order.')->collapsible()->schema([
                Repeater::make('sections.items')->hiddenLabel()->addActionLabel('Add an organisation')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                    ->schema([
                        TextInput::make('name')->label('Name')->required()->maxLength(160)->columnSpanFull(),
                        CuratorPicker::make('logo')->label('Logo')->extraFieldWrapperAttributes(['class' => 'ath-fit ath-fit--thumb'])->columnSpanFull()
                            ->helperText('Shown on the left of the card, on a plain background. A logo with a transparent background looks best.'),
                        RichEditor::make('description')->label('What it is')->columnSpanFull()
                            ->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('7rem')
                            ->helperText('A few sentences. Links are shown underlined.'),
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
        $items = collect($s['items'] ?? [])->filter(fn ($i) => filled($i['name'] ?? null))->values();
        $ids = $items->map(fn ($i) => $one($i['logo'] ?? 0))->push($one($s['banner_media_id'] ?? 0))->filter()->all();
        $media = $ids ? Media::whereIn('id', $ids)->get()->keyBy('id') : collect();
        $img = fn ($id, ?string $alt = null) => ($m = $media[$one($id)] ?? null) ? ['url' => $m->url, 'alt' => $alt ?: ($m->alt ?: ''), 'width' => $m->width, 'height' => $m->height] : null;
        $blank = fn ($h) => trim(html_entity_decode(strip_tags((string) $h))) === '';

        return [
            'banner' => $img($s['banner_media_id'] ?? null),
            'items' => $items->map(fn ($i) => [
                'name' => $i['name'], 'logo' => $img($i['logo'] ?? null, $i['name'].' logo'), 'html' => $blank($i['description'] ?? '') ? '' : (string) $i['description'],
            ])->all(),
        ];
    }
}
