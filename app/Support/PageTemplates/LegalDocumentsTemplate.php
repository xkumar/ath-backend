<?php

namespace App\Support\PageTemplates;

use Filament\Forms\Components\RichEditor;
use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Str;

/**
 * "Legal documents" (designed in docs/mockups/legal-documents.html): the title and two paragraphs, a row of jump links with the
 * number of documents in each group, then the groups (government documents, membership certificates...) as grids of pictures.
 * A picture opens large in the photo viewer. A field left empty shows the text in DEFAULTS.
 */
class LegalDocumentsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Legal Documents',
    ];

    public static function label(): string
    {
        return 'Legal documents';
    }

    public static function fields(): array
    {
        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Cover picture (optional)')->columnSpanFull()
                    ->helperText('Shown beside the title and introduction, on the right, like the pictures of the destination pages (3:2, for example 1200 × 800 px). On a phone it comes above the title. Leave empty for no picture.'),
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Introduction')->rows(4)->columnSpanFull(),
                RichEditor::make('sections.body_text')->label('Text')->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('9rem')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Groups of documents')->description('Each group has a heading and its pictures. The heading is also a jump link under the introduction, with the number of documents.')->collapsible()->schema([
                Repeater::make('sections.groups')->hiddenLabel()->addActionLabel('Add a group')->defaultItems(0)->reorderable()->collapsible()->columnSpanFull()
                    ->itemLabel(fn (array $state): ?string => $state['heading'] ?? null)
                    ->schema([
                        TextInput::make('heading')->label('Heading')->required()->maxLength(160)->columnSpanFull(),
                        CuratorPicker::make('photo_ids')->label('Documents')->multiple()->columnSpanFull()
                            ->helperText('Shown as a grid; drag to change the order. The name under each one is the picture\'s caption in the media library (else its description), and it opens large with that name.'),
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
        $ids = fn ($v) => collect((array) $v)->map(fn ($x) => is_array($x) ? ($x['id'] ?? null) : $x)->filter()->values()->all();
        $groups = collect($s['groups'] ?? [])->filter(fn ($g) => filled($g['heading'] ?? null))->values();
        $all = array_merge($groups->flatMap(fn ($g) => $ids($g['photo_ids'] ?? []))->all(), $ids($s['banner_media_id'] ?? []));
        $media = $all ? Media::whereIn('id', $all)->get()->keyBy('id') : collect();
        $pic = fn ($id) => ($m = $media[$id] ?? null) ? ['url' => $m->url, 'alt' => $m->alt ?: (string) $m->caption, 'caption' => (string) ($m->caption ?: $m->alt), 'width' => $m->width, 'height' => $m->height] : null;
        $banner = $pic($ids($s['banner_media_id'] ?? [])[0] ?? 0);

        return [
            'banner' => $banner ? ['url' => $banner['url'], 'alt' => $banner['alt'], 'width' => $banner['width'], 'height' => $banner['height']] : null,
            'groups' => $groups->map(fn ($g) => [
                'id' => 'lg-'.Str::slug($g['heading']), 'heading' => $g['heading'],
                'photos' => collect($ids($g['photo_ids'] ?? []))->map($pic)->filter()->values()->all(),
            ])->filter(fn ($g) => count($g['photos']))->values()->all(),
        ];
    }
}
