<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Support\TeamProfile;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;

/** The /team/ page: a full-width banner, a short text and the photo of every active team member. */
class TeamTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Meet our team',
        'intro' => 'The guides, cooks, office team and representatives who plan and lead your trip. Every one of them lives and works in the places you are coming to see.',
    ];

    public static function label(): string
    {
        return 'Team';
    }

    public static function fields(): array
    {
        return [
            CuratorPicker::make('sections.banner_media_id')->label('Banner image')->columnSpanFull()->helperText('Full width, 3:1 (for example 2400 x 800 pixels).'),
            TextInput::make('sections.heading')->label('Title (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
            RichEditor::make('sections.team_intro')->label('Short text under the title')->columnSpanFull()
                ->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('6rem')
                ->helperText('Shown in the size of normal text. Longer than about 250 characters, it is cut with a "Read more" button. Leave empty to use the default text.'),
            Placeholder::make('team_note')->label('')->content('The people are added under Website > Team members. Drag them there to change the order.')->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $banner = ($id = ($page->sections['banner_media_id'] ?? null)) ? Media::find(is_array($id) ? ($id[0] ?? null) : $id) : null;

        return [
            'banner' => TeamProfile::image($banner, $page->title),
            'members' => TeamProfile::active()->get()->map(fn ($t) => TeamProfile::card($t))->values()->all(),
        ];
    }
}
