<?php

namespace App\Console\Commands;

use App\Support\RestoreOriginalNames;
use Illuminate\Console\Command;

/** The command form of the Media library's "Restore original names" button. Run it with --dry-run first. */
class MediaRestoreNames extends Command
{
    protected $signature = 'media:restore-names {--dry-run : only report what would change}';

    protected $description = 'Rename imported pictures back to the file names they had on the old site';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $r = RestoreOriginalNames::run($dry);

        foreach (array_slice($r['renamed'], 0, 10, true) as $from => $to) {
            $this->line("  $from  ->  $to");
        }
        $this->info(count($r['renamed']).($dry ? ' pictures would be renamed.' : ' pictures renamed.'));
        foreach ($r['skipped'] as $s) {
            $this->warn('Skipped '.$s);
        }
        $this->info($r['texts'].($dry ? ' texts would be updated to the new addresses.' : ' texts updated to the new addresses.'));

        return self::SUCCESS;
    }
}
