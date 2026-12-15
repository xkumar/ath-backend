<?php

namespace App\Support\PageTemplates;

use App\Models\Page;
use App\Models\Review;
use App\Models\Setting;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * "Customer reviews" (designed in docs/mockups/reviews.html): the title, a rating summary, a card for each review site, buttons
 * to filter by site and all the written reviews. The reviews are under Reviews & Trust > Reviews, the counts and addresses of the
 * review sites are in Site settings. In a text, {total-reviews} becomes the total number of reviews on all four sites (rounded down to a hundred).
 */
class ReviewsTemplate extends PageTemplate
{
    public const DEFAULTS = [
        'heading' => 'What travellers say about us',
        'lead' => 'Real reviews from Tripadvisor, Google, Trustpilot and Exped Review. More than {total-reviews} travellers have shared their experience.',
        'summary_score' => '5.0',
        'summary_title' => 'Rated 5 out of 5 by more than {total-reviews} travellers',
        'summary_text' => 'Across Tripadvisor, Google, Trustpilot and Exped Review. We never edit or remove reviews.',
        'video_label' => 'Watch video reviews',
        'video_url' => '/video-reviews/',
        'cta_title' => 'Travelled with us?',
        'cta_text' => 'Your review helps other travellers choose with confidence.',
        'cta_primary_label' => 'Write a review on Tripadvisor',
        'cta_secondary_label' => 'Review us on Google',
    ];

    /** The review sites, in the order they are shown. */
    public const SITES = [
        'tripadvisor' => ['name' => 'Tripadvisor', 'color' => '#00AA6C'],
        'google' => ['name' => 'Google', 'color' => '#FBBC04'],
        'trustpilot' => ['name' => 'Trustpilot', 'color' => '#00B67A'],
        'exped' => ['name' => 'Exped Review', 'color' => '#1C55AD'],
    ];

    public static function label(): string
    {
        return 'Customer reviews';
    }

    public static function fields(): array
    {
        $d = self::DEFAULTS;
        $h = fn (string $name, string $label) => TextInput::make("sections.$name")->label($label)->placeholder($d[$name] ?? null);
        $t = fn (string $name, string $label, int $rows = 2) => Textarea::make("sections.$name")->label($label)->rows($rows)->placeholder($d[$name] ?? null);

        return [
            Placeholder::make('reviews_note')->label('')->columnSpanFull()
                ->content('The reviews themselves are under Reviews & Trust > Reviews. The review counts and addresses of Tripadvisor, Google, Trustpilot and Exped Review are in Site settings. In any text below, {total-reviews} becomes the total of the four review counts, rounded down to a hundred (4,827 shows as 4,800).'),

            Section::make('Top of the page')->columns(2)->collapsible()->schema([
                $h('heading', 'Title (H1)')->columnSpanFull(), $t('lead', 'Intro text')->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Rating summary')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.summary_show')->label('Show the summary')->default(true)->columnSpanFull(),
                $h('summary_score', 'Score'), $h('summary_title', 'Headline'), $t('summary_text', 'Text')->columnSpanFull(),
                Toggle::make('sections.platforms_show')->label('Show a card for each review site')->default(true)->columnSpanFull(),
            ])->columnSpanFull(),

            Section::make('Reviews')->columns(2)->collapsible()->collapsed()->schema([
                $h('video_label', 'Link to the video reviews: text'), TextInput::make('sections.video_url')->label('Link to the video reviews: address')->placeholder($d['video_url'])
                    ->helperText('Leave the text empty to hide the link.'),
            ])->columnSpanFull(),

            Section::make('Box at the bottom')->columns(2)->collapsible()->collapsed()->schema([
                Toggle::make('sections.cta_show')->label('Show the box')->default(true)->columnSpanFull(),
                $h('cta_title', 'Title'), $t('cta_text', 'Text'),
                $h('cta_primary_label', 'Gold button: text'), TextInput::make('sections.cta_primary_url')->label('Gold button: link')->url()->placeholder('Empty: the Tripadvisor address of Site settings'),
                $h('cta_secondary_label', 'Outline button: text'), TextInput::make('sections.cta_secondary_url')->label('Outline button: link')->url()->placeholder('Empty: the Google address of Site settings'),
            ])->columnSpanFull(),
        ];
    }

    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    public static function data(Page $page): array
    {
        $s = Setting::pluck('value', 'key');
        $hidden = Review::hiddenSources();
        $sites = collect(self::SITES)->except($hidden)->map(fn ($v, $k) => $v + [
            'id' => $k, 'count' => ($n = (int) ($s["{$k}_review_count"] ?? 0)) ?: null, 'url' => ($s["{$k}_url"] ?? null) ?: null,
        ]);
        $page_s = (array) ($page->sections ?? []);
        // {total-reviews}: the total of the four counts in Site settings, rounded down to a hundred, whether or not a site is shown on the page
        $total = (int) collect(array_keys(self::SITES))->sum(fn ($k) => (int) ($s["{$k}_review_count"] ?? 0));
        $totalText = $total >= 100 ? number_format((int) (floor($total / 100) * 100)) : ($total ? (string) $total : '');
        // with no review counts entered yet, "more than {total-reviews}" is left out instead of leaving a gap
        $fill = fn (?string $t) => $t === null ? null : trim(preg_replace('/\s+/', ' ', $totalText !== '' ? str_replace('{total-reviews}', $totalText, $t) : str_replace('{total-reviews}', '', preg_replace('/\s*more than\s*\{total-reviews\}\s*/i', ' ', $t))));

        $reviews = Review::query()->when($hidden, fn ($q) => $q->whereNotIn('source', $hidden))->orderByDesc('is_featured')->orderByRaw('reviewed_at is null')->orderByDesc('reviewed_at')->orderBy('sort')->orderByDesc('id')->limit(300)->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name, 'country' => $r->country ?: null, 'rating' => max(1, min(5, (int) $r->rating)), 'title' => $r->title ?: null,
                'body' => trim(strip_tags((string) $r->body)), 'source' => isset(self::SITES[$r->source]) ? $r->source : null,
                'date' => $r->reviewed_at?->format('M Y'),
            ])->filter(fn ($r) => $r['body'] !== '')->values();

        return [
            'sites' => $sites->values()->all(),
            'total' => $totalText,
            'reviews' => $reviews->all(),
            'sources' => $reviews->pluck('source')->filter()->unique()->values()->all(),
            // the texts with {total-reviews} filled in (the page shows these; the editor keeps the marker)
            'texts' => [
                'lead' => $fill($page_s['lead'] ?? self::DEFAULTS['lead']) ?: null,
                'summary_title' => $fill($page_s['summary_title'] ?? self::DEFAULTS['summary_title']) ?: null,
            ],
            'tripadvisor_url' => ($s['tripadvisor_url'] ?? null) ?: null, 'google_url' => ($s['google_url'] ?? null) ?: null,   // the bottom box's buttons keep their addresses even when a site is switched off
        ];
    }
}
