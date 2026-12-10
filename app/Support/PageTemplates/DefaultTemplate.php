<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;

class DefaultTemplate extends PageTemplate
{
    public static function label(): string
    {
        return 'Standard text page';
    }

    public static function fields(): array
    {
        return [
            CuratorPicker::make('sections.banner_media_id')->label('Banner picture (optional)')->columnSpanFull()
                ->helperText('Shown to the right of the title and intro (above them on a phone). A landscape picture works best, for example 1200 x 800 pixels. Leave empty for no picture.'),
            Textarea::make('sections.intro')->label('Intro')->rows(3)->columnSpanFull(),
            RichEditor::make('sections.body')->label('Page text')->columnSpanFull(),
        ];
    }

    public static function data(Page $page): array
    {
        $id = $page->sections['banner_media_id'] ?? null;
        $m = $id ? Media::find(is_array($id) ? ($id[0] ?? null) : $id) : null;

        return ['banner' => $m ? ['url' => $m->url, 'alt' => $m->alt ?: $page->title, 'width' => $m->width, 'height' => $m->height] : null];
    }
}
