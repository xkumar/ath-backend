<?php

namespace App\Support\TeamImport;

use App\Models\TeamMember;
use App\Support\TripImport\ImageFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** "Import from current site" for the team: reads a member's page and saves a hidden (not shown) member with a review report. */
final class TeamUrlImport
{
    /** @param list<string> $categories */
    public function run(string $url, array $categories = []): TeamMember
    {
        @set_time_limit(300);
        $url = TeamExtractor::normalizeUrl($url);
        $slug = basename(rtrim($url, '/'));

        $old = TeamMember::withTrashed()->where('slug', $slug)->first();
        if ($old && ! $old->trashed()) {
            throw new RuntimeException("This person is already on the new site (\"{$old->name}\"). Open them from the list to change them.");
        }

        try {
            $res = Http::timeout(60)->withUserAgent('Mozilla/5.0 (Ace the Himalaya team import)')->get($url);
        } catch (\Throwable) {
            throw new RuntimeException('The current site could not be reached. Try again in a moment.');
        }
        if ($res->status() === 404) {
            throw new RuntimeException('That page was not found on the current site. Check the address.');
        }
        if (! $res->successful()) {
            throw new RuntimeException('The current site answered with an error ('.$res->status().'). Try again in a moment.');
        }

        $d = (new TeamExtractor)->extract($res->body(), $url);
        $images = new ImageFetcher;
        // a member that was deleted earlier is cleared out for good in the same step, so a failed import leaves them in the trash
        $member = DB::transaction(function () use ($old, $images, $d, $categories, $url) {
            $old?->forceDelete();

            return (new TeamImporter(fn ($ref, $alt) => $images->media($ref, $alt)))->import($d, $categories, ['imported_from' => $url]);
        });
        $member->timestamps = false;
        $member->forceFill(['import_report' => $this->report($d, $member, $images, $categories)])->saveQuietly();

        return $member->fresh();
    }

    private function report(array $d, TeamMember $m, ImageFetcher $images, array $categories): array
    {
        $found = [
            'Words in the biography' => str_word_count(strip_tags(($m->intro ?? '').' '.($m->more_info ?? ''))),
            'Photo galleries' => count((array) $m->galleries),
            'Gallery pictures' => array_sum(array_map(fn ($g) => count($g['photo_ids'] ?? []), (array) $m->galleries)),
            'Certificates' => count((array) $m->certificates),
            'Links to pages of the site' => count($d['links']['internal'] ?? []),
        ];
        $empty = [];
        foreach ([[$m->designation, 'Designation'], [$m->photo_media_id, 'Photo'], [$m->intro, 'Intro text'], [$m->more_info, 'More info'], [$m->galleries, 'Photo gallery'], [$m->certificates, 'Certificates'], [$m->seo, 'SEO title and description']] as [$v, $label]) {
            if (blank($v)) {
                $empty[] = $label;
            }
        }

        $check = ['The member is hidden: switch "Shown" on when you have checked them.'];
        $check[] = $categories ? 'Categories: '.collect($categories)->map(fn ($k) => TeamMember::CATEGORIES[$k] ?? $k)->implode(', ').' (chosen in the form)' : 'No category was set (the old page has none): choose one so the member appears in the right group on Meet our team.';
        if ($m->certificates) {
            $check[] = 'Certificate names were made from the picture file names, and the awarding body is empty: edit them under Certificates.';
        }
        if (! empty($d['banner'])) {
            $check[] = 'The old page has a banner picture at the top; it was not imported (a team member has no banner field).';
        }
        if ($m->reviews()->exists() || $m->videoReviews()->exists()) {
            $check[] = 'Linked again: '.$m->reviews()->count().' review(s) and '.$m->videoReviews()->count().' video review(s) that were tagged to this person before the team was cleared.';
        }
        if ($m->intro && $m->more_info === null) {
            $check[] = 'The old page has one block of text only, so it is all in the Intro.';
        }

        return [
            'source' => $d['source_url'],
            'at' => now()->toIso8601String(),
            'found' => $found,
            'empty' => $empty,
            'images' => ['new' => $images->downloaded, 'reused' => $images->reused, 'failed' => array_values(array_unique($images->failed))],
            'internal_links' => $d['links']['internal'] ?? [],
            'external_links' => count($d['links']['external'] ?? []),
            'check' => $check,
        ];
    }
}
