<?php

namespace App\Console\Commands;

use App\Support\FrontendCache;
use App\Support\OriginalName;
use Awcodes\Curator\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tidies the media library without breaking anything that uses a picture:
 *  1. identical pictures (same fingerprint) are merged into one entry; everything that used a copy now uses the one that stays;
 *  2. every picture is moved into a year/month folder under a clean name (lower case, hyphens): the month it had on the old site
 *     (a file made by tools/media_dates.py), else the month it was added to the library. Entries keep their id.
 *  3. the addresses of moved pictures inside blog posts are updated.
 * Run it with --dry-run first: it only tells what it would do.
 */
class MediaTidy extends Command
{
    protected $signature = 'media:tidy {--dates= : JSON file {clean-file-name: "YYYY/MM"} from tools/media_dates.py} {--dry-run : only report}';

    protected $description = 'Merge identical pictures and move every picture into its year/month folder';

    /** Keys of the JSON in pages, home page sections and settings that hold a picture id (or a list of them). */
    private const KEY = '/media|photo|image|logo|avatar|thumb|banner|hero|picture|cover/i';

    private const NOT_AN_ID = '/(count|size|width|height|ratio|limit|max|min|per|sort|order|total)$/i';

    /** @var array<int,int> merged id => id that stays */
    private array $merge = [];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $dates = $this->option('dates') ? json_decode(File::get($this->option('dates')), true) : [];
        $disk = Storage::disk('public');

        // 1. fingerprints
        $all = Media::orderBy('id')->get();
        foreach ($all as $m) {
            if (blank($m->content_hash) && $disk->exists($m->path)) {
                $m->content_hash = sha1_file($disk->path($m->path));
                if (! $dry) {
                    $m->saveQuietly();
                }
            }
        }

        // 2. what merges: for each group of identical files the one already in a year/month folder stays (else the oldest entry)
        $inMonth = fn (Media $m) => (bool) preg_match('#^\d{4}/\d{2}/#', (string) $m->path);
        foreach ($all->filter(fn ($m) => filled($m->content_hash) && $disk->exists($m->path))->groupBy('content_hash') as $group) {
            if ($group->count() < 2) {
                continue;
            }
            $keep = $group->sortBy(fn ($m) => [$inMonth($m) ? 0 : 1, $m->id])->first();
            foreach ($group as $m) {
                if ($m->id !== $keep->id) {
                    $this->merge[$m->id] = $keep->id;
                }
            }
        }
        $this->info(count($this->merge).' pictures are copies of another one and will be merged.');

        // 3. where everything moves to
        $moves = [];   // id => new path
        $taken = [];
        foreach ($all as $m) {
            $taken[strtolower($m->path)] = true;
        }
        foreach ($all->reject(fn ($m) => isset($this->merge[$m->id]) || ! $disk->exists($m->path)) as $m) {
            $base = pathinfo($m->path, PATHINFO_FILENAME);
            $ext = strtolower(pathinfo($m->path, PATHINFO_EXTENSION));
            $clean = Str::slug(preg_replace('/-\d+x\d+$/', '', $base)) ?: 'image';
            $key = $clean.($ext ? '.'.$ext : '');
            $folder = $dates[$key] ?? ($m->created_at?->format('Y/m') ?? now()->format('Y/m'));
            $path = "$folder/$key";
            // a picture from the old site keeps the name it had there (see media:restore-names)
            if (OriginalName::uploadPath((string) $m->source_url) || strtolower($path) === strtolower($m->path)) {
                continue;
            }
            for ($n = 1; isset($taken[strtolower($path)]) && strtolower($path) !== strtolower($m->path); $n++) {
                $path = "$folder/$clean-$n".($ext ? '.'.$ext : '');
            }
            $taken[strtolower($path)] = true;
            $moves[$m->id] = $path;
        }
        $oldSite = collect($moves)->filter(fn ($to) => isset($dates[basename($to)]) && str_starts_with($to, $dates[basename($to)].'/'))->count();
        $this->info(count($moves)." pictures will move ($oldSite into the month they had on the old site, the rest into the month they were added).");

        if ($dry) {
            $this->line('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        // 4. merge: repoint everything that used a copy, then delete the copy
        DB::transaction(fn () => $this->repoint($this->merge));
        $freed = 0;
        foreach ($this->merge as $dupId => $keepId) {
            $dup = Media::find($dupId);
            $keep = Media::find($keepId);
            if ($dup && $keep && $dup->path !== $keep->path && $disk->exists($dup->path)) {
                $freed += (int) $dup->size;
                $disk->delete($dup->path);
            }
            $dup?->deleteQuietly();
        }
        $this->info('Merged: '.count($this->merge).' copies removed, '.round($freed / 1048576, 1).' MB freed.');

        // 5. move
        $renames = [];
        foreach ($moves as $id => $to) {
            $m = Media::find($id);
            $from = $m->path;
            if (! $disk->exists($from)) {
                continue;
            }
            File::ensureDirectoryExists(dirname($disk->path($to)));
            if (! $disk->move($from, $to)) {
                $this->warn("could not move $from");

                continue;
            }
            try {
                $m->forceFill(['path' => $to, 'directory' => dirname($to), 'name' => pathinfo($to, PATHINFO_FILENAME)])->saveQuietly();
            } catch (\Throwable $e) {
                $disk->move($to, $from);   // the entry did not take the new path: the file goes back
                $this->warn("kept $from: ".$e->getMessage());

                continue;
            }
            $renames[$from] = $to;
        }
        $this->info('Moved: '.count($renames).' pictures.');

        // 6. pictures that blog posts show by their address but that are not library entries: they move too (a copy of a library picture is replaced by it)
        $library = Media::pluck('id', 'path')->all();
        foreach (DB::table('posts')->where('body', 'like', '%/storage/%')->get(['id', 'body', 'published_at']) as $p) {
            preg_match_all('#/storage/([^"\'\s>)]+)#', $p->body, $found);
            foreach (array_unique($found[1]) as $raw) {
                $old = urldecode($raw);
                if (isset($renames[$old]) || isset($library[$old]) || ! $disk->exists($old)) {
                    continue;
                }
                $hash = sha1_file($disk->path($old));
                if ($same = Media::where('content_hash', $hash)->first()) {
                    $renames[$old] = $same->path;   // the library already has this picture: the post uses it
                    $disk->delete($old);

                    continue;
                }
                $ext = strtolower(pathinfo($old, PATHINFO_EXTENSION));
                $clean = Str::slug(preg_replace('/-\d+x\d+$/', '', pathinfo($old, PATHINFO_FILENAME))) ?: 'image';
                $key = $clean.($ext ? '.'.$ext : '');
                $folder = $dates[$key] ?? ($p->published_at ? Carbon::parse($p->published_at)->format('Y/m') : now()->format('Y/m'));
                $to = "$folder/$key";
                for ($n = 1; $disk->exists($to) || isset($library[$to]); $n++) {
                    $to = "$folder/$clean-$n".($ext ? '.'.$ext : '');
                }
                File::ensureDirectoryExists(dirname($disk->path($to)));
                if ($disk->move($old, $to)) {
                    $renames[$old] = $to;
                }
            }
        }

        // the addresses in the posts
        $changed = 0;
        foreach (DB::table('posts')->where('body', 'like', '%/storage/%')->get(['id', 'body']) as $p) {
            $body = $p->body;
            foreach ($renames as $from => $to) {
                $body = str_replace(['/storage/'.$from, '/storage/'.str_replace(' ', '%20', $from)], '/storage/'.$to, $body);   // also the way a space is written in an address
            }
            if ($body !== $p->body) {
                DB::table('posts')->where('id', $p->id)->update(['body' => $body]);
                $changed++;
            }
        }
        $this->info("Blog posts updated: $changed.");

        // 7. folders that are empty now
        foreach (collect($disk->allDirectories())->sortByDesc(fn ($d) => substr_count($d, '/'))->all() as $dir) {   // the deepest first
            if (! $disk->allFiles($dir) && ! $disk->allDirectories($dir)) {
                $disk->deleteDirectory($dir);
            }
        }

        FrontendCache::everything();   // the website kept copies with the old picture addresses
        FrontendCache::flush();
        $this->info('The website was told to refresh its saved copies.');

        return self::SUCCESS;
    }

    /** Everything that holds a picture id: columns with a foreign key to the library, lists of ids, and the JSON of pages, home sections and settings. */
    private function repoint(array $map): void
    {
        if (! $map) {
            return;
        }
        $table = (new Media)->getTable();

        // columns with a foreign key to the library (trips.card_image_id, team_members.photo_media_id, the trip_media pivot...)
        $fks = DB::select('select table_name t, column_name c from information_schema.key_column_usage where table_schema = database() and referenced_table_name = ?', [$table]);
        foreach ($fks as $fk) {
            foreach ($map as $from => $to) {
                // IGNORE: a row that would then be a second identical row (a trip listing the same picture twice) is left to the clean-up below
                DB::statement("update ignore `{$fk->t}` set `{$fk->c}` = ? where `{$fk->c}` = ?", [$to, $from]);
            }
        }

        // JSON lists of ids in their own columns (itinerary days) and the JSON of pages / home sections / settings
        $jsonCols = [['itinerary_days', 'photo_ids'], ['itinerary_days', 'media_ids'], ['pages', 'sections'], ['homepage_sections', 'data'], ['settings', 'value']];
        foreach ($jsonCols as [$t, $c]) {
            if (! \Schema::hasColumn($t, $c)) {
                continue;
            }
            foreach (DB::table($t)->whereNotNull($c)->get(['id', $c]) as $row) {
                $data = json_decode($row->$c, true);
                if (! is_array($data)) {
                    continue;
                }
                $new = $this->walk($data, $map, in_array($c, ['photo_ids', 'media_ids'], true));
                if ($new !== $data) {
                    DB::table($t)->where('id', $row->id)->update([$c => json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                }
            }
        }
    }

    /** @param array<mixed> $v */
    private function walk(array $v, array $map, bool $isIdList = false): array
    {
        foreach ($v as $k => $x) {
            if (is_array($x)) {
                $idList = $isIdList || (is_string($k) && preg_match(self::KEY, $k) && ! preg_match(self::NOT_AN_ID, $k) && $x && ! array_filter($x, fn ($e) => ! is_int($e)));
                $v[$k] = $this->walk($x, $map, $idList);
            } elseif (is_int($x) && ($isIdList || (is_string($k) && preg_match(self::KEY, $k) && ! preg_match(self::NOT_AN_ID, $k))) && isset($map[$x])) {
                $v[$k] = $map[$x];
            }
        }
        if ($isIdList && array_is_list($v)) {
            $v = array_values(array_unique($v));   // two copies of a picture that were both listed become one
        }

        return $v;
    }
}
