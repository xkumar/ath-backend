<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Support\PostBody;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * One programme under "Responsible travel" (for example the Covid-19 emergency response): a banner picture, the title (the page title),
 * the text and a photo gallery. Link to it from a card of the Responsible travel page.
 */
class ResponsibleProjectTemplate extends PageTemplate
{
    public static function label(): string
    {
        return 'Responsible travel: project page (banner, text, photo gallery)';
    }

    public static function fields(): array
    {
        return [
            Section::make('Banner')->collapsible()->schema([
                CuratorPicker::make('sections.banner_media_id')->label('Banner picture')->columnSpanFull()
                    ->helperText('A wide picture across the top of the page, cropped to 3:1 (for example 2400 × 800 px). The page title above is the heading shown on the page.'),
            ])->columnSpanFull(),

            Section::make('Text')->columnSpanFull()->schema([
                RichEditor::make('sections.body')->hiddenLabel()->minHeight('20rem')
                    ->toolbarButtons([['h2', 'h3'], ['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['blockquote'], ['clearFormatting'], ['undo', 'redo']]),
            ]),

            Section::make('Photo gallery')->columnSpanFull()->collapsible()->schema([
                TextInput::make('sections.gallery_title')->label('Gallery heading')->placeholder('Photo gallery')->maxLength(120),
                CuratorPicker::make('sections.photo_ids')->label('Photos (the first photo is the main one; drag to reorder)')->multiple()->columnSpanFull(),
            ]),
        ];
    }

    public static function defaults(): array
    {
        return ['gallery_title' => 'Photo gallery'];
    }

    public static function data(Page $page): array
    {
        $s = (array) ($page->sections ?? []);
        $id = fn ($v) => is_array($v) ? ($v['id'] ?? $v[0] ?? null) : $v;
        $photoIds = collect((array) ($s['photo_ids'] ?? []))->map($id)->filter()->values()->all();
        $bannerId = $id($s['banner_media_id'] ?? null);
        $media = Media::whereIn('id', array_merge($photoIds, $bannerId ? [$bannerId] : []))->get()->keyBy('id');
        $img = fn ($m) => $m ? ['url' => $m->url, 'alt' => $m->alt ?: $page->title, 'width' => $m->width, 'height' => $m->height] : null;
        $html = trim(strip_tags((string) ($s['body'] ?? ''))) === '' ? '' : PostBody::prepare((string) $s['body'])['html'];

        return [
            'banner' => $img($media[$bannerId] ?? null),
            'html' => $html,
            'gallery_title' => ($s['gallery_title'] ?? null) ?: self::defaults()['gallery_title'],
            'photos' => collect($photoIds)->map(fn ($i) => $img($media[$i] ?? null))->filter()->values()->all(),
        ];
    }
}
