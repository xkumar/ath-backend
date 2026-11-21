<?php

namespace App\Console\Commands;

use App\Models\TeamMember;
use App\Support\MediaImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Loads the team from the mockup folder (docs/mockups/team): names, designations, photos, and the full profiles in database/seeders/data/team-featured.json. */
class ImportTeam extends Command
{
    protected $signature = 'team:import {--source=../docs/mockups : the mockups folder} {--only=* : only these names (leave out to import everyone)}';

    protected $description = 'Import the team members (and their pictures) from the mockup data';

    private const CATEGORY = [
        'Trekking Guide' => 'trekking-guide', 'Trekking Guides' => 'trekking-guide', 'Tour Guide' => 'tour-guide', 'Climbing Guide' => 'climbing-guide',
        'Camping Cook' => 'camping-cook', 'Mountain Biking Guide' => 'mountain-biking-guide',
    ];

    public function handle(): int
    {
        $src = rtrim(base_path($this->option('source')), '/');
        $roles = json_decode(File::get($src.'/team/roles.json'), true);
        $photos = collect(json_decode(File::get($src.'/team/manifest.json'), true))->mapWithKeys(fn ($m) => [$m['name'] => $m['img']]);
        $featured = json_decode(File::get(database_path('seeders/data/team-featured.json')), true);

        $copy = function (?string $rel, string $alt) use ($src) {
            if (! $rel || ! is_file($from = $src.'/'.$rel)) {
                return null;
            }
            $to = 'team/'.basename($rel);
            if (! is_file(storage_path('app/public/'.$to))) {
                File::ensureDirectoryExists(storage_path('app/public/team'));
                File::copy($from, storage_path('app/public/'.$to));
            }

            return MediaImporter::fromPath($to, $alt);
        };

        $n = 0;
        $only = array_map('mb_strtolower', (array) $this->option('only'));
        foreach (array_keys($roles) as $i => $name) {
            if ($only && ! collect($only)->contains(fn ($o) => str_contains(mb_strtolower($name), $o))) {
                continue;
            }
            $role = $roles[$name];
            if (str_starts_with($role, '[')) {
                $role = null;
            }
            $f = $featured[$name] ?? [];
            $data = [
                'name' => $name, 'designation' => $f['designation'] ?? $role,
                'categories' => $f['categories'] ?? array_values(array_filter([self::CATEGORY[$role] ?? (str_starts_with((string) $role, 'Representative') ? 'representatives' : (($role && ! isset(self::CATEGORY[$role])) ? 'administration' : null))])),
                'photo_media_id' => $copy($photos[$name] ?? null, $name)?->id, 'sort' => $i, 'is_active' => true,
            ];
            if ($f) {
                $data += [
                    'chips' => collect($f['chips'])->map(fn ($c) => ['text' => $c['text'], 'icon' => $c['icon'] ? 'chip-'.$c['icon'] : null])->all(), 'intro' => $f['intro'], 'more_info' => $f['more_info'] ?: null, 'quote' => $f['quote'], 'contact' => $f['contact'] ?? null, 'seo' => $f['seo'],
                    'galleries' => $f['gallery'] ? [['title' => 'Photos', 'photo_ids' => collect($f['gallery'])->map(fn ($p, $k) => $copy($p, $name.' photo '.($k + 1))?->id)->filter()->values()->all()]] : [],
                    'certificates' => collect($f['certificates'])->map(fn ($c) => ['media_id' => $copy($c['image'], $c['title'])?->id, 'title' => $c['title'], 'awarding_body' => $c['awarding_body']])->values()->all(),
                ];
            }
            $slug = $f['slug'] ?? Str::slug($name);
            TeamMember::withTrashed()->where('name', $name)->first()?->update(['slug' => $slug]);
            TeamMember::withTrashed()->updateOrCreate(['slug' => $slug], $data);
            $n++;
        }
        $this->info("Imported $n team members.");

        return self::SUCCESS;
    }
}
