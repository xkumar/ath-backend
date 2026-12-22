<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Models\VideoReview;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/** "They Aced It!": every video review with a filter by trip. The videos themselves are under Reviews & Trust > Video Reviews. */
class VideoReviewsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'They Aced It!',
        'intro' => 'Hear from travellers in their own words, filmed on the trail and after their trips.',
        'cta_title' => 'Plan your trip with a local expert',
        'cta_text' => 'Tell us your dates and interests and we will reply within one business day.',
        'cta_primary_label' => 'Contact us',
        'cta_primary_url' => '/contact-us/',
        'cta_secondary_label' => 'Browse trips',
        'cta_secondary_url' => '/',
    ];

    public static function label(): string
    {
        return 'Video reviews';
    }

    public static function fields(): array
    {
        return [
            TextInput::make('sections.heading')->label('Heading (H1)')->placeholder(self::DEFAULTS['heading'])->columnSpanFull(),
            Textarea::make('sections.intro')->label('Intro text')->rows(2)->placeholder(self::DEFAULTS['intro'])->columnSpanFull(),
            Placeholder::make('videos_note')->label('')->content('The videos are managed under Reviews & Trust > Video Reviews. The filter buttons are the trips each video is linked to.')->columnSpanFull(),
            Section::make('Box at the bottom')->columns(2)->schema([
                Toggle::make('sections.cta_show')->label('Show the box')->default(true)->columnSpanFull(),
                TextInput::make('sections.cta_title')->label('Title')->placeholder(self::DEFAULTS['cta_title']),
                Textarea::make('sections.cta_text')->label('Text')->rows(2)->placeholder(self::DEFAULTS['cta_text']),
                TextInput::make('sections.cta_primary_label')->label('Gold button: text')->placeholder(self::DEFAULTS['cta_primary_label']),
                TextInput::make('sections.cta_primary_url')->label('Gold button: link')->placeholder(self::DEFAULTS['cta_primary_url']),
                TextInput::make('sections.cta_secondary_label')->label('Outline button: text')->placeholder(self::DEFAULTS['cta_secondary_label']),
                TextInput::make('sections.cta_secondary_url')->label('Outline button: link')->placeholder(self::DEFAULTS['cta_secondary_url']),
            ])->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $items = VideoReview::with(['thumbnailMedia', 'trips:id,title'])->orderByDesc('created_at')->orderBy('sort')->orderByDesc('id')->get()
            ->map(fn ($v) => [
                'title' => $v->title,
                'trips' => $v->trips->pluck('title')->values()->all(),
                'code' => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', (string) $v->youtube_url, $m) ? $m[1] : null,
                'thumbnail' => $v->thumbnailMedia?->url,
            ])->filter(fn ($v) => $v['code'])->values();

        // The filter chips: the trip with the most videos first; equal counts keep the order of the videos.
        $trips = $items->pluck('trips')->flatten()->countBy()->sortDesc()->keys()->map(fn ($title) => (string) $title);

        return ['items' => $items, 'trips' => $trips];
    }
}
