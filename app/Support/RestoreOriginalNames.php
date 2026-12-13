<?php

namespace App\Support;

use Awcodes\Curator\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Gives pictures that came from the old site their original file names back (and their original year/month folder), using the old
 * address the library recorded for each; pictures without one are left alone. Addresses written inside texts (blog posts, pages,
 * trips and other fields) are changed with them. Running it again does nothing more.
 */
class RestoreOriginalNames
{
    /** Where the renames are written down (storage/app/private). */
    private const LOG = 'media-restore-names.json';

    /** Tables that are records of the past or passing data: their old addresses are left as they are. */
    private const LEAVE = ['curator', 'cache', 'cache_locks', 'sessions', 'jobs', 'failed_jobs', 'job_batches', 'migrations', 'email_logs', 'activity_logs', 'not_found_logs'];

    /** @return array{renamed: array<string, string>, skipped: list<string>, texts: int} with $dry, what would happen */
    public static function run(bool $dry = false): array
    {
        $disk = Storage::disk('public');
        $moves = [];   // old path => new path
        // every rename is written down before it is made: if a run stops halfway, the next one still updates the texts for it
        $log = Storage::disk('local')->exists(self::LOG) ? (array) json_decode(Storage::disk('local')->get(self::LOG), true) : [];
        $skipped = [];

        foreach (Media::where('source_url', 'like', '%/wp-content/uploads/%')->orderBy('id')->get() as $m) {
            $to = OriginalName::uploadPath($m->source_url);
            $from = $m->path;
            if (! $to || $to === $from) {
                continue;
            }
            if (! $disk->exists($from)) {
                $skipped[] = "$from: the file is missing";

                continue;
            }
            $caseOnly = strcasecmp($from, $to) === 0;
            if (in_array($to, $moves, true) || Media::where('path', $to)->where('id', '!=', $m->id)->get()->contains(fn ($o) => $o->path === $to) || (! $caseOnly && $disk->exists($to))) {
                $skipped[] = "$from: another file already has the name $to";

                continue;
            }
            if (! $dry) {
                File::ensureDirectoryExists(dirname($disk->path($to)));
                // in two steps, so that a change of capitals only also works where the file system ignores capitals
                $log[$from] = $to;
                Storage::disk('local')->put(self::LOG, json_encode($log));
                $tmp = $from.'.renaming';
                if (! $disk->move($from, $tmp) || ! $disk->move($tmp, $to)) {
                    $skipped[] = "$from: could not be renamed";

                    continue;
                }
                $m->forceFill(['path' => $to, 'directory' => dirname($to), 'name' => pathinfo($to, PATHINFO_FILENAME)])->saveQuietly();
            }
            $moves[$from] = $to;
        }

        // renames of an earlier run too: their texts may still hold the old address
        $texts = self::rewrite($moves + array_filter($log, fn ($to) => $disk->exists($to)), $dry);

        if (! $dry && ($moves || $texts)) {
            FrontendCache::everything();   // the website kept copies with the old picture addresses
            FrontendCache::flush();
        }

        return ['renamed' => $moves, 'skipped' => $skipped, 'texts' => $texts];
    }

    /** Changes the old addresses in every text column that holds them. @return int how many values changed */
    private static function rewrite(array $moves, bool $dry): int
    {
        if (! $moves) {
            return 0;
        }
        $map = [];
        foreach ($moves as $from => $to) {
            $map[$from] = $to;
            $map[str_replace('/', '\\/', $from)] = str_replace('/', '\\/', $to);   // as written inside JSON
            $map[str_replace(' ', '%20', $from)] = str_replace(' ', '%20', $to);
        }
        $columns = DB::select("select table_name as t, column_name as c from information_schema.columns where table_schema = database() and data_type in ('char','varchar','tinytext','text','mediumtext','longtext','json')");
        $changed = 0;
        foreach ($columns as $col) {
            if (in_array($col->t, self::LEAVE, true)) {
                continue;
            }
            foreach (DB::table($col->t)->where($col->c, 'like', '%20%')->distinct()->pluck($col->c) as $old) {
                $new = strtr((string) $old, $map);
                if ($new === (string) $old) {
                    continue;
                }
                $changed++;
                if (! $dry) {
                    // matched as plain text, which also finds the value in a JSON column
                    DB::table($col->t)->whereRaw("cast(`{$col->c}` as char) = ?", [$old])->update([$col->c => $new]);
                }
            }
        }

        return $changed;
    }
}
