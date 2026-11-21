<?php

namespace App\Support;

use App\Models\TeamMember;
use Awcodes\Curator\Models\Media;

/** A team member as the website needs it: pictures resolved to urls, empty parts left out. */
class TeamProfile
{
    public static function image(?Media $m, string $fallbackAlt = ''): ?array
    {
        return $m ? ['url' => $m->url, 'alt' => $m->alt ?: $fallbackAlt, 'width' => $m->width, 'height' => $m->height] : null;
    }

    /** For the /team/ list. */
    public static function card(TeamMember $t): array
    {
        return [
            'name' => $t->name, 'slug' => $t->slug, 'designation' => $t->designation, 'categories' => $t->categories ?? [],
            'photo' => self::image($t->photoMedia, $t->name),
        ];
    }

    /** For the member page. */
    public static function full(TeamMember $t): array
    {
        $ids = collect($t->galleries ?? [])->flatMap(fn ($g) => self::photoIds($g))->merge(collect($t->certificates ?? [])->pluck('media_id'))->filter()->unique()->all();
        $media = Media::whereIn('id', $ids)->get()->keyBy('id');

        return self::card($t) + [
            'chips' => collect($t->chips ?? [])->filter(fn ($c) => filled($c['text'] ?? null))->map(fn ($c) => ['text' => $c['text'], 'icon' => $c['icon'] ?? null])->values()->all(),
            'intro' => $t->intro ?: null,
            'more_info' => $t->more_info ?: null,
            'quote' => $t->quote ?: null,
            'video_code' => ($t->has_video && $t->video_code) ? trim($t->video_code) : null,
            'galleries' => collect($t->galleries ?? [])->map(fn ($g) => [
                'title' => ($g['title'] ?? null) ?: 'Photos',
                'photos' => collect(self::photoIds($g))->map(fn ($id) => self::image($media[$id] ?? null, $t->name))->filter()->values()->all(),
            ])->filter(fn ($g) => $g['photos'])->values()->all(),
            'certificates' => collect($t->certificates ?? [])->map(fn ($c) => [
                'title' => $c['title'] ?? '', 'awarding_body' => $c['awarding_body'] ?? null, 'image' => self::image($media[$c['media_id'] ?? null] ?? null, $c['title'] ?? ''),
            ])->filter(fn ($c) => $c['title'] !== '' || $c['image'])->values()->all(),
            'reviews' => $t->reviews()->with('trips:id,title')->orderByRaw('reviews.reviewed_at is null')->orderByDesc('reviews.reviewed_at')->orderByDesc('reviews.id')->get()->map(fn ($r) => [
                'name' => $r->name, 'country' => $r->country, 'rating' => $r->rating, 'title' => $r->title, 'body' => $r->body, 'source' => $r->source, 'date' => $r->reviewed_at?->toDateString(), 'trip' => $r->trips->first()?->title,
            ])->values()->all(),
            'video_reviews' => $t->videoReviews()->with('thumbnailMedia')->orderBy('video_reviews.sort')->get()->map(fn ($v) => [
                'title' => $v->title, 'code' => preg_match('~(?:v=|youtu\.be/|embed/)([\w-]{6,})~', (string) $v->youtube_url, $m) ? $m[1] : null, 'thumbnail' => $v->thumbnailMedia?->url,
            ])->filter(fn ($v) => $v['code'])->values()->all(),
            'trips' => self::trips($t),
            'contact' => self::contact($t),
            'seo' => $t->seo,
        ];
    }

    /** The picture ids of one gallery, in the order chosen (a list of ids; older records kept them as [{media_id}]). */
    private static function photoIds(array $g): array
    {
        $ids = $g['photo_ids'] ?? collect($g['photos'] ?? [])->pluck('media_id')->all();

        return collect($ids)->map(fn ($i) => is_array($i) ? ($i['id'] ?? null) : $i)->filter()->values()->all();
    }

    public static function active()
    {
        return TeamMember::with('photoMedia')->where('is_active', true)->orderBy('sort')->orderBy('id');
    }

    /** The trips this person leads, as trip cards, in the order chosen. */
    public static function trips(TeamMember $t): array
    {
        $ids = array_values(array_filter((array) $t->led_trip_ids));
        if (! $ids) {
            return [];
        }
        $trips = \App\Models\Trip::published()->whereIn('id', $ids)->with(['cardImage', 'priceTiers' => fn ($q) => $q->whereNull('departure_id')])->get()->keyBy('id');
        $api = app(\App\Http\Controllers\Api\TripController::class);

        return collect($ids)->map(fn ($id) => $trips[$id] ?? null)->filter()->map(fn ($trip) => $api->card($trip))->values()->all();
    }

    /** The contact card of a representative: the number and WhatsApp of the Ace expert chosen from Site settings. */
    public static function contact(TeamMember $t): ?array
    {
        $name = $t->contact['expert'] ?? null;
        if (! $name) {
            return null;
        }
        $expert = collect(app(\App\Http\Controllers\Api\SiteController::class)->show()->getData(true)['data']['experts'] ?? [])->firstWhere('name', $name);
        if (! $expert || empty($expert['phone'])) {
            return null;
        }
        $rows = array_values(array_filter([
            $expert['whatsapp_url'] ? ['icon' => 'chip-chat', 'label' => 'WhatsApp', 'value' => $expert['phone'], 'url' => $expert['whatsapp_url']] : null,
            ['icon' => 'chip-phone', 'label' => 'Phone', 'value' => $expert['phone'], 'url' => 'tel:'.$expert['tel']],
        ]));

        return ['title' => ($t->contact['title'] ?? null) ?: 'Contact '.strtok($t->name, ' '), 'text' => ($t->contact['text'] ?? null) ?: null, 'rows' => $rows];
    }
}
