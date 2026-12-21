<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Models\Media;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "About us" (designed in docs/mockups/about-us.html): intro with video, the milestones counter, the story, vision and
 * mission, values, reasons to travel with us, responsible travel, recognition, the people and a closing box.
 * Every text is edited in Pages; a field left empty shows the text in DEFAULTS.
 */
class AboutTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'About Ace the Himalaya',
        'intro' => 'Ace the Himalaya is a premier adventure travel company based in Kathmandu, Nepal. We run treks, mountain biking, peak climbing, rafting, wildlife safaris, cultural tours and fully customised journeys across Nepal, Bhutan and Tibet.',
        'tagline' => '<p>Whether you travel solo, with family, with a student group or as a corporate team, we make sure every journey is safe, memorable and authentically Himalayan.</p>',
        'hero_primary_label' => 'Browse trips',
        'hero_primary_url' => '/',
        'hero_secondary_label' => 'Talk to an expert',
        'hero_secondary_url' => '/contact-us/',
        'story_kicker' => 'The story of Ace',
        'story_heading' => 'From a freelance trekking leader to a fully Nepali-owned company',
        'vision_heading' => 'Our vision',
        'mission_heading' => 'Our mission',
        'values_kicker' => 'What matters to us',
        'values_heading' => 'The values we work by',
        'voices_kicker' => 'Travellers\' voices',
        'voices_heading' => 'What our travellers say',
        'voices_text' => 'Real reviews from people who walked with us.',
        'voices_link_label' => 'Read more reviews',
        'give_kicker' => 'Responsible travel',
        'give_heading' => 'Travel that gives back',
        'award_kicker' => 'Recognition',
        'award_heading' => 'Travellers\' Choice Best of the Best',
        'people_kicker' => 'Our people',
        'people_heading' => 'The people behind your trip',
        'people_button_label' => 'Meet our team',
        'people_button_url' => '/team/',
        'cta_title' => 'Plan your trip with a local expert',
        'cta_text' => 'Tell us your dates and interests and we will reply within one business day.',
        'cta_primary_label' => 'Contact us',
        'cta_primary_url' => '/contact-us/',
        'cta_secondary_label' => 'Browse trips',
        'cta_secondary_url' => '/',
    ];

    public static function label(): string
    {
        return 'About us';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $h = fn (string $name, string $label) => TextInput::make("sections.$name")->label($label)->placeholder($d[$name] ?? null);
        $t = fn (string $name, string $label, int $rows = 3) => Textarea::make("sections.$name")->label($label)->rows($rows)->placeholder($d[$name] ?? null);
        $rich = fn (string $name, string $label) => RichEditor::make("sections.$name")->label($label)->toolbarButtons([['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo']])->minHeight('9rem')->columnSpanFull();
        $items = fn (string $name, string $label, string $add, int $max = 20) => Repeater::make("sections.$name")->label($label)->addActionLabel($add)->reorderable()->columns(1)->defaultItems(0)->maxItems($max)
            ->itemLabel(fn (array $state) => $state['title'] ?? null)->schema([TextInput::make('title')->required(), Textarea::make('text')->rows(2)->required()]);

        return [
            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                $h('heading', 'Title (H1)'),
                $t('intro', 'Intro text')->columnSpanFull(), $rich('tagline', 'Text'),
                $h('hero_primary_label', 'Gold button: text'), $h('hero_primary_url', 'Gold button: link'),
                $h('hero_secondary_label', 'Outline button: text'), $h('hero_secondary_url', 'Outline button: link'),
                CuratorPicker::make('sections.hero_media_id')->label('Video picture')->helperText('16:9 picture with the play button over it.'),
                TextInput::make('sections.video_url')->label('Video (YouTube link)')->placeholder('https://www.youtube.com/watch?v=...')->url(),
            ])->columnSpanFull(),

            Section::make('Numbers')->collapsible()->collapsed()->schema([
                Repeater::make('sections.stats')->label('Numbers')->addActionLabel('Add a number')->reorderable()->columns(2)->defaultItems(0)->maxItems(6)
                    ->itemLabel(fn (array $state) => ($state['value'] ?? '').' '.($state['label'] ?? ''))
                    ->schema([TextInput::make('value')->required()->maxLength(20)->placeholder('97.4%')->helperText('A + or % at the end is shown in gold.'), TextInput::make('label')->required()->maxLength(60)->placeholder('trip success rate')]),
            ])->columnSpanFull(),

            Section::make('The story')->columns(2)->collapsible()->collapsed()->schema([
                $h('story_kicker', 'Small heading'), $h('story_heading', 'Heading'),
                CuratorPicker::make('sections.story_media_id')->label('Photo')->helperText('Portrait photo, for example of the founder.')->columnSpanFull(),
                $rich('story_body', 'Text'),
                Textarea::make('sections.story_quote')->label('Quote (optional)')->rows(2), TextInput::make('sections.story_quote_by')->label('Quote by'),
                TextInput::make('sections.story_link_label')->label('Link: text (optional)')->placeholder('Meet our founder'), TextInput::make('sections.story_link_url')->label('Link: address'),
            ])->columnSpanFull(),

            Section::make('Vision and mission')->columns(2)->collapsible()->collapsed()->schema([
                $h('vision_heading', 'Vision: heading'), $h('mission_heading', 'Mission: heading'),
                RichEditor::make('sections.vision_text')->label('Vision')->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('9rem'),
                RichEditor::make('sections.mission_text')->label('Mission')->toolbarButtons([['bold', 'italic', 'link'], ['undo', 'redo']])->minHeight('9rem'),
            ])->columnSpanFull(),

            Section::make('Values')->collapsible()->collapsed()->schema([
                $h('values_kicker', 'Small heading'), $h('values_heading', 'Heading'), $items('values', 'Values', 'Add a value', 8),
            ])->columnSpanFull(),

            Section::make('Why travel with us')->collapsible()->collapsed()->schema([
                Placeholder::make('why_note')->label('')->content('This section shows the "Why choose Ace" points and the link of the home page (Website > Homepage sections > Why Ace). Change them there. The video below is only for this page.'),
                TextInput::make('sections.why_video_url')->label('Video (YouTube link)')->placeholder('https://www.youtube.com/watch?v=...')->url()
                    ->helperText('Shown on the right of the points. Left empty, the points use the full width.'),
                CuratorPicker::make('sections.why_media_id')->label('Video picture (optional)')->helperText('16:9 picture with the play button over it. Left empty, the YouTube picture is used.'),
            ])->columnSpanFull(),

            Section::make('Responsible travel')->columns(2)->collapsible()->collapsed()->schema([
                $h('give_kicker', 'Small heading'), $h('give_heading', 'Heading'),
                $rich('give_body', 'Text and points')->helperText('Write the text, then put each point as a bullet. The bullets are shown with ticks.'),
                TextInput::make('sections.give_link_label')->label('Link: text (optional)')->placeholder('Read about responsible travel')->helperText('Fill this in to show a link under the text.'),
                TextInput::make('sections.give_link_url')->label('Link: address')->placeholder('/responsible-travel/')->helperText('Left empty, the link opens the Responsible travel page.'),
                CuratorPicker::make('sections.give_media_id')->label('Photo')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Traveller reviews')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.voices_show')->label('Show this section')->default(true)->columnSpanFull(),
                $h('voices_kicker', 'Small heading'), $h('voices_heading', 'Heading'), $t('voices_text', 'Text', 2)->columnSpanFull(),
                TextInput::make('sections.voices_count')->label('Reviews shown')->numeric()->minValue(1)->maxValue(6)->placeholder('3'),
                $h('voices_link_label', 'Link: text'), TextInput::make('sections.voices_link_url')->label('Link: address')->placeholder('/reviews/'),
                \Filament\Forms\Components\Placeholder::make('voices_note')->label('')->content('Shows the newest reviews (featured ones first) from Reviews & Trust > Reviews.')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Recognition')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.award_show')->label('Show this section')->default(true)->columnSpanFull(),
                $h('award_kicker', 'Small heading'), $h('award_heading', 'Heading'),
                $t('award_text', 'Text', 4)->columnSpanFull(),
                TextInput::make('sections.award_link_label')->label('Link: text (optional)'), TextInput::make('sections.award_link_url')->label('Link: address'),
                Repeater::make('sections.award_photos')->label('Photos of the awards')->addActionLabel('Add an award photo')->defaultItems(0)->reorderable()->columnSpanFull()->grid(3)
                    ->helperText('Shown as a slider beside the text. Drag to change the order.')
                    ->schema([
                        CuratorPicker::make('photo')->label('Photo')->extraFieldWrapperAttributes(['class' => 'ath-fit ath-fit--thumb']),
                    ]),
            ])->columnSpanFull(),

            Section::make('Our people')->columns(2)->collapsible()->collapsed()->schema([
                $h('people_kicker', 'Small heading'), $h('people_heading', 'Heading'),
                $t('people_text', 'Text (a blank line starts a new paragraph)', 8)->columnSpanFull(),
                CuratorPicker::make('sections.people_media_id')->label('Team photo')->columnSpanFull(),
                $h('people_button_label', 'Button: text'), TextInput::make('sections.people_button_url')->label('Button: link')->placeholder('/team/'),
            ])->columnSpanFull(),

            Section::make('Box at the bottom')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.cta_show')->label('Show the box')->default(true)->columnSpanFull(),
                $h('cta_title', 'Title'), $t('cta_text', 'Text', 2),
                $h('cta_primary_label', 'Gold button: text'), $h('cta_primary_url', 'Gold button: link'),
                $h('cta_secondary_label', 'Outline button: text'), $h('cta_secondary_url', 'Outline button: link'),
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
        $one = fn ($id) => is_array($id) ? ($id[0] ?? 0) : ($id ?: 0);
        $ids = array_filter(array_map($one, [$s['hero_media_id'] ?? 0, $s['story_media_id'] ?? 0, $s['give_media_id'] ?? 0, $s['people_media_id'] ?? 0, $s['why_media_id'] ?? 0, ]));
        $awardIds = collect($s['award_photos'] ?? [])->map(fn ($a) => $one($a['photo'] ?? 0))->filter()->all();
        $media = Media::whereIn('id', array_merge($ids, $awardIds))->get()->keyBy('id');
        $img = function ($id) use ($media, $one) {
            $m = $media[$one($id)] ?? null;

            return $m ? ['url' => $m->url, 'alt' => $m->alt ?: '', 'width' => $m->width, 'height' => $m->height] : null;
        };
        $youtube = fn ($url) => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', (string) $url, $m) ? $m[1] : null;
        $code = $youtube($s['video_url'] ?? '');
        $whyCode = $youtube($s['why_video_url'] ?? '');

        $featured = \App\Models\Review::where('is_featured', true)->exists();
        $reviews = \App\Models\Review::when($featured, fn ($q) => $q->where('is_featured', true))->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id')
            ->limit(max(1, min(6, (int) ($s['voices_count'] ?? 3))))->get()
            ->map(fn ($r) => ['name' => $r->name, 'country' => $r->country, 'rating' => (int) $r->rating, 'title' => $r->title, 'body' => \Illuminate\Support\Str::limit(trim(strip_tags((string) $r->body)), 220), 'source' => ucfirst((string) $r->source)])->values();

        return [
            'reviews' => $reviews,
            'video' => $code ? ['code' => $code, 'thumb' => $img($s['hero_media_id'] ?? null)] : null,
            'story_image' => $img($s['story_media_id'] ?? null),
            'give_image' => $img($s['give_media_id'] ?? null),
            'people_image' => $img($s['people_media_id'] ?? null),
            // the same points as the "Why choose Ace" section of the home page
            'why' => (function () use ($whyCode, $s, $img) {
                $d = \App\Models\HomepageSection::where('type', 'why_ace')->where('is_active', true)->value('data') ?: [];
                $points = collect($d['points'] ?? [])->filter(fn ($p) => filled($p['title'] ?? null))->map(fn ($p) => ['title' => $p['title'], 'text' => $p['text'] ?? '', 'icon' => $p['icon'] ?? null])->values()->all();

                return $points ? ['eyebrow' => $d['eyebrow'] ?? 'Why Ace?', 'heading' => $d['heading'] ?? 'Why choose Ace the Himalaya', 'intro' => $d['intro'] ?? null, 'points' => $points,
                    'video' => $whyCode ? ['code' => $whyCode, 'thumb' => $img($s['why_media_id'] ?? null)] : null,
                    'link_label' => ($d['link_label'] ?? null) ?: null, 'link_url' => ($d['link_url'] ?? null) ?: null] : null;
            })(),
            'award_images' => collect($s['award_photos'] ?? [])->map(fn ($a) => ['image' => $img($a['photo'] ?? null)])->filter(fn ($a) => $a['image'])->values()->all(),
        ];
    }
}
