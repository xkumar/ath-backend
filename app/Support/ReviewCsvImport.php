<?php

namespace App\Support;

use App\Models\Review;
use App\Models\Trip;
use App\Models\VideoReview;
use App\Support\TripImport\ImageFetcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Replaces the reviews and video reviews with those of the old site's testimonials export (CSV):
 * a row with a YouTube code is a video review (title, YouTube link, thumbnail from "Image URL"); every other row is a text review.
 * Reviewer photos are not imported (the site draws initials). Trip and team-member links of the reviews that are replaced are kept
 * when the same review (same name and title) or the same video (same YouTube code) comes back; the Exped reviews are kept unless asked.
 */
final class ReviewCsvImport
{
    private const SOURCES = ['trip advisor' => 'tripadvisor', 'tripadvisor' => 'tripadvisor', 'trust pilot' => 'trustpilot', 'trustpilot' => 'trustpilot', 'google review' => 'google', 'google' => 'google'];

    private const STARS = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5];

    /** The source of the reviews that have no category in the export (the old site showed them as TripAdvisor reviews). */
    public string $defaultSource = 'tripadvisor';

    /** @var array<string, list<string>> YouTube code => slugs of the trips the old site showed the video on (optional) */
    public array $videoTrips = [];

    /** @var array<string, string> extra trip names of the export => slug of a trip on this site */
    public array $tripAliases = [];

    public bool $keepExped = true;

    /** @return list<array<string, string>> */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }
        $h = fopen($path, 'r');
        $head = fgetcsv($h, 0, ',', '"', '');
        if (! $head) {
            throw new RuntimeException('The file is empty.');
        }
        $head = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), $head);
        $rows = [];
        while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_combine($head, array_pad(array_slice($r, 0, count($head)), count($head), ''));
        }
        fclose($h);
        foreach (['id', 'Title', 'Content', 'Date', 'youtube_video_embedded_code'] as $need) {
            if (! in_array($need, $head, true)) {
                throw new RuntimeException("The file has no \"{$need}\" column.");
            }
        }

        return $rows;
    }

    /** Plain text of a review: tags and entities out, line breaks kept (one blank line between paragraphs). */
    public static function text(?string $s): string
    {
        $s = (string) $s;
        $s = preg_replace('~<br\s*/?>|</p>|</div>|</li>~i', "\n", $s) ?? $s;
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $s);
        $s = preg_replace('/[ \t]+/', ' ', $s) ?? $s;
        $s = preg_replace('/ *\n */', "\n", $s) ?? $s;
        $s = preg_replace('/\n{3,}/', "\n\n", $s) ?? $s;

        return trim($s);
    }

    /** "Trek - 14 Days", "trek-14-days", "Trek" -> "trek" */
    private static function tripKey(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
        $s = preg_replace('/\s*\b\d+\s*days?\b$/', '', trim($s)) ?? $s;

        return trim($s);
    }

    /**
     * Reads the rows and works out what would be imported, without touching the database.
     *
     * @param  list<array<string, string>>  $rows
     * @return array{videos: list<array>, reviews: list<array>, report: array}
     */
    public function plan(array $rows): array
    {
        $trips = Trip::whereNull('deleted_at')->get(['id', 'slug', 'title']);
        $index = [];
        foreach ($trips as $t) {
            $index[self::tripKey($t->slug)] = $t->id;
            $index[self::tripKey($t->title)] = $t->id;
        }
        foreach ($this->tripAliases as $name => $slug) {
            if ($t = $trips->firstWhere('slug', $slug)) {
                $index[self::tripKey($name)] = $t->id;
            }
        }

        $videos = [];
        $reviews = [];
        $seen = [];
        $report = ['rows' => count($rows), 'videos' => 0, 'reviews' => 0, 'duplicates' => 0, 'skipped' => [], 'rating_guessed' => [], 'no_date' => 0, 'no_name' => 0, 'trip_linked' => 0, 'trip_unmatched' => [], 'sources' => []];

        foreach ($rows as $r) {
            $id = trim($r['id'] ?? '');
            $name = trim(preg_replace('/\s+/', ' ', ($r['testimony_name'] ?? '') ?: ($r['reviewer_name'] ?? '')) ?? '');
            $title = trim(self::text($r['Title'] ?? ''));
            $date = preg_match('/^(\d{4})-\d{2}-\d{2}/', trim($r['Date'] ?? ''), $m) && (int) $m[1] >= 1990 ? substr(trim($r['Date']), 0, 10) : null;
            $code = trim($r['youtube_video_embedded_code'] ?? '');

            if ($code !== '') {
                if (! preg_match('/^[\w-]{11}$/', $code)) {
                    $report['skipped'][] = "{$id}: the YouTube code \"{$code}\" is not valid";

                    continue;
                }
                if (isset($seen['v'.$code])) {
                    $report['duplicates']++;

                    continue;
                }
                $seen['v'.$code] = true;
                $videos[] = ['id' => $id, 'title' => $name ?: ($title ?: 'Video review'), 'code' => $code, 'image' => trim($r['Image URL'] ?? ''), 'date' => $date];

                continue;
            }

            $body = self::text($r['Content'] ?? '');
            if ($body === '') {
                $report['skipped'][] = "{$id}: no review text (\"{$title}\")";

                continue;
            }
            $key = mb_strtolower($name.'|'.$title).'|'.md5(mb_strtolower(preg_replace('/\s+/', ' ', $body) ?? ''));
            if (isset($seen[$key])) {
                $report['duplicates']++;

                continue;
            }
            $seen[$key] = true;

            $star = trim($r['review_star'] ?? '');
            $word = mb_strtolower(trim($r['rating_overall'] ?? ''));
            $rating = ctype_digit($star) && (int) $star >= 1 && (int) $star <= 5 ? (int) $star : (self::STARS[$word] ?? (ctype_digit($word) && (int) $word >= 1 && (int) $word <= 5 ? (int) $word : null));
            if ($rating === null) {
                $rating = 5;
                $report['rating_guessed'][] = $id;
            }
            $source = self::SOURCES[mb_strtolower(trim(explode('|', $r['Review Category'] ?? '')[0]))] ?? $this->defaultSource;
            $report['sources'][$source] = ($report['sources'][$source] ?? 0) + 1;
            if (! $date) {
                $report['no_date']++;
            }
            if ($name === '') {
                $report['no_name']++;
            }

            $tripName = trim($r['trip_name'] ?? '');
            $tripId = $tripName !== '' ? ($index[self::tripKey($tripName)] ?? null) : null;
            if ($tripId) {
                $report['trip_linked']++;
            } elseif ($tripName !== '' && mb_strtolower($tripName) !== 'general') {
                $report['trip_unmatched'][$tripName] = ($report['trip_unmatched'][$tripName] ?? 0) + 1;
            }

            $country = trim(preg_replace('/\s+/', ' ', $r['country'] ?? '') ?? '');
            $reviews[] = ['id' => $id, 'name' => $name !== '' ? $name : 'Traveller', 'country' => $country !== '' ? Str::limit($country, 80, '') : null, 'rating' => $rating, 'title' => $title !== '' ? Str::limit($title, 255, '') : null,
                'body' => $body, 'date' => $date, 'source' => $source, 'trip_id' => $tripId];
        }

        // newest first: the order the lists and the carousels show
        usort($videos, fn ($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
        usort($reviews, fn ($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
        arsort($report['trip_unmatched']);
        $report['videos'] = count($videos);
        $report['reviews'] = count($reviews);

        return ['videos' => $videos, 'reviews' => $reviews, 'report' => $report];
    }

    /** Replaces the current reviews and video reviews with the planned ones. @return array<string, mixed> the plan's report plus what was done */
    public function run(array $plan): array
    {
        $fetcher = new ImageFetcher;
        // thumbnails first (a download that fails must not leave the site half changed)
        $thumbs = [];
        foreach ($plan['videos'] as $v) {
            $thumbs[$v['code']] = null;
            foreach (preg_split('/\s*\|\s*/', $v['image']) ?: [] as $url) {   // an export can hold several pictures in one cell: the first that loads is used
                if ($url !== '' && ($m = $fetcher->media($url, $v['title']))) {
                    $thumbs[$v['code']] = $m->id;
                    break;
                }
            }
        }

        $done = DB::transaction(function () use ($plan, $thumbs) {
            // links to keep: by YouTube code for videos, by name and title for reviews
            $videoLinks = [];
            foreach (VideoReview::with(['trips:id', 'teamMembers:id'])->get() as $v) {
                if (preg_match('/(?:v=|embed\/|youtu\.be\/)([\w-]{11})/', (string) $v->youtube_url, $m)) {
                    $videoLinks[$m[1]] = ['trips' => $v->trips->pluck('id')->all(), 'team' => $v->teamMembers->pluck('id')->all()];
                }
            }
            $drop = Review::withTrashed()->when($this->keepExped, fn ($q) => $q->whereIn('source', ['tripadvisor', 'google', 'trustpilot', 'direct']));
            $reviewLinks = [];
            foreach ((clone $drop)->with(['trips:id', 'teamMembers:id'])->get() as $r) {
                if ($r->trips->isNotEmpty() || $r->teamMembers->isNotEmpty()) {
                    $reviewLinks[mb_strtolower($r->name.'|'.$r->title)] = ['trips' => $r->trips->pluck('id')->all(), 'team' => $r->teamMembers->pluck('id')->all()];
                }
            }

            $removed = ['reviews' => (clone $drop)->count(), 'videos' => VideoReview::count()];
            (clone $drop)->get()->each->forceDelete();
            VideoReview::query()->get()->each->delete();

            $made = ['reviews' => 0, 'videos' => 0, 'video_trip_links' => 0, 'review_trip_links' => 0, 'kept_links' => 0];
            foreach ($plan['videos'] as $i => $v) {
                $video = VideoReview::create(['title' => Str::limit($v['title'], 255, ''), 'youtube_url' => 'https://www.youtube.com/watch?v='.$v['code'], 'thumbnail_media_id' => $thumbs[$v['code']] ?? null, 'sort' => $i]);
                $trips = array_map('intval', $videoLinks[$v['code']]['trips'] ?? []);
                $team = array_map('intval', $videoLinks[$v['code']]['team'] ?? []);
                if ($trips || $team) {
                    $made['kept_links']++;
                }
                foreach ((array) ($this->videoTrips[$v['code']] ?? []) as $slug) {
                    if ($tid = Trip::where('slug', $slug)->value('id')) {
                        $trips[] = $tid;
                    }
                }
                $trips = array_values(array_unique($trips));
                $video->trips()->sync($trips);
                $video->teamMembers()->sync(array_values(array_unique($team)));
                $made['video_trip_links'] += count($trips);
                $made['videos']++;
            }
            foreach ($plan['reviews'] as $i => $r) {
                $review = Review::create(['name' => Str::limit($r['name'], 255, ''), 'country' => $r['country'], 'rating' => $r['rating'], 'title' => $r['title'], 'body' => $r['body'], 'reviewed_at' => $r['date'], 'source' => $r['source'], 'sort' => $i, 'is_featured' => false]);
                $old = $reviewLinks[mb_strtolower($r['name'].'|'.$r['title'])] ?? null;
                $trips = array_values(array_unique(array_filter(array_merge($old['trips'] ?? [], [$r['trip_id']]))));
                if ($old) {
                    $made['kept_links']++;
                }
                if ($trips) {
                    $review->trips()->sync($trips);
                    $made['review_trip_links'] += count($trips);
                }
                if (! empty($old['team'])) {
                    $review->teamMembers()->sync($old['team']);
                }
                $made['reviews']++;
            }

            return ['removed' => $removed, 'created' => $made];
        });

        FrontendCache::flush();

        return $plan['report'] + $done + ['thumbnails' => ['new' => $fetcher->downloaded, 'reused' => $fetcher->reused, 'failed' => array_values(array_unique($fetcher->failed))]];
    }
}
