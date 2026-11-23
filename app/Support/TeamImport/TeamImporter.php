<?php

namespace App\Support\TeamImport;

use App\Models\Review;
use App\Models\TeamMember;
use App\Models\VideoReview;
use Awcodes\Curator\Models\Media;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Saves a team member read by TeamExtractor. Pictures come through `$media`, which turns an address into a library entry. */
final class TeamImporter
{
    /** @param Closure(?string, ?string): ?Media $media */
    public function __construct(private Closure $media) {}

    /** "ang-phuri-sherpa-trekking-license.jpg" -> "Ang Phuri Sherpa Trekking License" (the old pages give no certificate names). */
    public static function titleFromFile(string $url): string
    {
        $stem = pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
        $stem = preg_replace('/(?:[-_.]\d+x\d+|[-_.]\d+)+$/', '', urldecode($stem)) ?? $stem;   // "-300x200", "-2", ".14_1" at the end are not part of the name

        return Str::headline(str_replace(['_', '-'], ' ', $stem)) ?: 'Certificate';
    }

    /** @param list<string> $categories keys of TeamMember::CATEGORIES */
    public function import(array $d, array $categories = [], array $extra = []): TeamMember
    {
        $slug = Str::slug($d['slug'] ?? $d['name'] ?? '');
        if ($slug === '' || blank($d['name'] ?? null)) {
            throw new RuntimeException('The page has no name.');
        }
        $media = $this->media;

        return DB::transaction(function () use ($d, $categories, $extra, $slug, $media) {
            $galleries = [];
            foreach ($d['galleries'] ?? [] as $g) {
                $ids = array_values(array_unique(array_filter(array_map(fn ($u) => $media($u, ($d['name']).' – '.$g['title'])?->id, $g['pictures']))));
                if ($ids) {
                    $galleries[] = ['title' => $g['title'], 'photo_ids' => $ids];
                }
            }
            $certificates = [];
            foreach ($d['certificates'] ?? [] as $u) {
                $title = self::titleFromFile($u);
                if ($m = $media($u, $title)) {
                    $certificates[] = ['media_id' => $m->id, 'title' => $title, 'awarding_body' => null];
                }
            }

            $member = TeamMember::create(array_merge([
                'name' => $d['name'],
                'slug' => $slug,
                'designation' => $d['designation'] ?? null,
                'categories' => array_values(array_intersect($categories, array_keys(TeamMember::CATEGORIES))) ?: null,
                'photo_media_id' => ! empty($d['photo']) ? $media($d['photo'], $d['name'])?->id : null,
                'intro' => $d['intro'] ?? null,
                'more_info' => $d['more_info'] ?? null,
                'galleries' => $galleries ?: null,
                'certificates' => $certificates ?: null,
                'seo' => ! empty(array_filter((array) ($d['seo'] ?? []))) ? $d['seo'] : null,
                'sort' => ((int) TeamMember::withTrashed()->max('sort')) + 1,
                'is_active' => false,   // a draft: it is not on the website until it is switched on
            ], $extra));

            // the reviews and video reviews that were tagged to this person before the team was cleared come back
            $all = (array) (\App\Models\Setting::where('key', 'team_links_backup')->value('value') ?: []);
            $links = (array) ($all[$slug] ?? []);
            if ($links) {
                $member->reviews()->syncWithoutDetaching(Review::whereIn('id', (array) ($links['reviews'] ?? []))->pluck('id')->all());
                $member->videoReviews()->syncWithoutDetaching(VideoReview::whereIn('id', (array) ($links['videos'] ?? []))->pluck('id')->all());
            }

            return $member->fresh();
        });
    }
}
