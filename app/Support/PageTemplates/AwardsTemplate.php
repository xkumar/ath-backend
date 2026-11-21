<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Awards and achievements" (designed in docs/mockups/awards.html): the title and introduction, a row of jump links, the
 * awards one by one with their certificates, the local awards and the letters of appreciation. Every picture opens large
 * in the photo viewer. A field left empty shows the text in DEFAULTS.
 */
class AwardsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Awards and Achievements',
        'awards_label' => 'Tripadvisor and Travelife',
        'local_heading' => 'Local Awards',
        'community_heading' => 'Appreciation from Community',
    ];

    public static function label(): string
    {
        return 'Awards and achievements';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;

        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Cover picture (optional)')->columnSpanFull()
                    ->helperText('Shown beside the title and introduction, on the right, like the pictures of the destination pages (3:2, for example 1200 × 800 px). On a phone it comes above the title. Leave empty for no picture.'),
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder($d['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Introduction')->rows(5)->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Awards')->description('Newest first. The first one marked "Highlight" gets a gold frame.')->collapsible()->schema([
                TextInput::make('sections.awards_label')->label('Name in the jump links')->placeholder($d['awards_label']),
                Repeater::make('sections.awards')->hiddenLabel()->addActionLabel('Add an award')->defaultItems(0)->reorderable()->collapsible()->collapsed()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('label')->label('Year or tag')->placeholder('2026')->maxLength(40),
                        Toggle::make('featured')->label('Highlight')->inline(false),
                        TextInput::make('title')->required()->maxLength(160)->columnSpanFull(),
                        Textarea::make('text')->label('Text')->rows(3)->columnSpanFull(),
                        CuratorPicker::make('photo_ids')->label('Certificate pictures')->multiple()->columnSpanFull()
                            ->helperText('Shown beside the text, in one row. Each opens large with the award\'s title.'),
                    ])->columns(2),
            ])->columnSpanFull(),

            Section::make('Local awards')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.local_show')->label('Show this section')->default(true)->columnSpanFull(),
                TextInput::make('sections.local_label')->label('Small tag')->placeholder('TAAN · NMA'), TextInput::make('sections.local_heading')->label('Heading')->placeholder($d['local_heading']),
                Textarea::make('sections.local_text')->label('Text')->rows(3)->columnSpanFull(),
                CuratorPicker::make('sections.local_photo_ids')->label('Pictures')->multiple()->columnSpanFull()
                    ->helperText('Shown in one wide row. Each opens large with its caption, so name each picture in the media library.'),
            ])->columnSpanFull(),

            Section::make('Appreciation from the community')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.community_show')->label('Show this section')->default(true)->columnSpanFull(),
                TextInput::make('sections.community_heading')->label('Heading')->placeholder($d['community_heading'])->columnSpanFull(),
                Textarea::make('sections.community_text')->label('Text')->rows(2)->columnSpanFull(),
                CuratorPicker::make('sections.community_photo_ids')->label('Letters and certificates')->multiple()->columnSpanFull()
                    ->helperText('Shown as a grid with the name under each. The name is the picture\'s caption in the media library (else its description).'),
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
        $ids = fn ($v) => collect((array) $v)->map(fn ($x) => is_array($x) ? ($x['id'] ?? null) : $x)->filter()->values()->all();
        $awards = collect($s['awards'] ?? [])->filter(fn ($a) => filled($a['title'] ?? null))->values();
        $all = array_merge(
            $awards->flatMap(fn ($a) => $ids($a['photo_ids'] ?? []))->all(),
            $ids($s['local_photo_ids'] ?? []), $ids($s['community_photo_ids'] ?? []), $ids($s['banner_media_id'] ?? []),
        );
        $media = $all ? Media::whereIn('id', $all)->get()->keyBy('id') : collect();
        $pic = fn ($id) => ($m = $media[$id] ?? null) ? ['url' => $m->url, 'alt' => $m->alt ?: (string) $m->caption, 'caption' => (string) ($m->caption ?: $m->alt), 'width' => $m->width, 'height' => $m->height] : null;
        $pics = fn ($v) => collect($ids($v))->map($pic)->filter()->values()->all();
        $banner = $pic($ids($s['banner_media_id'] ?? [])[0] ?? 0);

        return [
            'banner' => $banner ? ['url' => $banner['url'], 'alt' => $banner['alt'], 'width' => $banner['width'], 'height' => $banner['height']] : null,
            'awards' => $awards->map(fn ($a) => [
                'label' => (string) ($a['label'] ?? ''), 'title' => $a['title'], 'text' => (string) ($a['text'] ?? ''), 'featured' => (bool) ($a['featured'] ?? false), 'photos' => $pics($a['photo_ids'] ?? []),
            ])->all(),
            'local' => ['photos' => $pics($s['local_photo_ids'] ?? [])],
            'community' => ['photos' => $pics($s['community_photo_ids'] ?? [])],
        ];
    }
}
