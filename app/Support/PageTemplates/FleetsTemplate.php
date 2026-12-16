<?php

namespace App\Support\PageTemplates;

use Filament\Forms\Components\RichEditor;
use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * "Our fleets" (designed in docs/mockups/our-fleets.html): the title with two paragraphs, then the pictures
 * of the vehicles in a grid (each opens large in the photo viewer). A field left empty shows the text in DEFAULTS.
 */
class FleetsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'Our Fleets',
        'lead' => 'Ace the Himalaya has its own fleet of modern and well-maintained vehicles (cars, van, coaster, bus etc) in association with Ace Transport. From air conditioned luxury sedans to sturdy and well-built landcruisers, from minivans (ideal for a small group of five to nine persons) to spacious buses that can accommodate a large group, the vehicles in our fleet meets your every need. The vehicles are well-maintained. The interiors are cleaned regularly and sanitized.',
        'body_text' => '<p>Our drivers are experienced, have a good road-safety record and possess a valid driving license. They have been trained to be sensitive to the client’s needs. With them at the wheel, you won’t have any safety concerns. On our fleet of vehicles, nothing but a smooth ride is ensured.</p>',
    ];

    public static function label(): string
    {
        return 'Our fleets';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;

        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                TextInput::make('sections.heading')->label('Title (H1)')->placeholder($d['heading'])->columnSpanFull(),
                Textarea::make('sections.lead')->label('Intro')->rows(5)->placeholder($d['lead'])->columnSpanFull(),
                RichEditor::make('sections.body_text')->label('Text')->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('9rem')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('The vehicles')->collapsible()->schema([
                CuratorPicker::make('sections.photo_ids')->label('Pictures of the fleet')->multiple()->columnSpanFull()
                    ->helperText('Three across on a laptop, two on a tablet and a phone. Drag to change the order. Each opens large, one after another. The picture\'s description and caption come from the media library, so name each vehicle there (for example "Toyota RAV4 SUV").'),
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
        $ids = collect((array) ($s['photo_ids'] ?? []))->map(fn ($v) => is_array($v) ? ($v['id'] ?? null) : $v)->filter()->values();
        $media = $ids->isNotEmpty() ? Media::whereIn('id', $ids->all())->get()->keyBy('id') : collect();

        return [
            'vehicles' => $ids->map(fn ($id) => ($m = $media[$id] ?? null) ? [
                'caption' => (string) ($m->caption ?: $m->alt ?: ''),
                'image' => ['url' => $m->url, 'alt' => $m->alt ?: (string) $m->caption, 'width' => $m->width, 'height' => $m->height],
            ] : null)->filter()->values()->all(),
        ];
    }
}
