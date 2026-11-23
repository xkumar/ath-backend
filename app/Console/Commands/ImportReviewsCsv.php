<?php

namespace App\Console\Commands;

use App\Support\ReviewCsvImport;
use Illuminate\Console\Command;

/** Replaces the reviews and video reviews with the old site's testimonials export. Use --dry-run first: it only prints what would happen. */
class ImportReviewsCsv extends Command
{
    protected $signature = 'reviews:import-csv {file : the Testimonials export (CSV)} {--dry-run : only show what would be done} {--replace-exped : also remove the Exped reviews} {--source=tripadvisor : source of the rows with no category} {--video-trips= : JSON file: YouTube code => trip slugs} {--aliases= : JSON file: trip name in the export => trip slug}';

    protected $description = 'Replace the reviews and video reviews with those of a testimonials CSV export';

    public function handle(): int
    {
        $import = new ReviewCsvImport;
        $import->keepExped = ! $this->option('replace-exped');
        $import->defaultSource = (string) $this->option('source');
        foreach (['video-trips' => 'videoTrips', 'aliases' => 'tripAliases'] as $opt => $prop) {
            if ($f = $this->option($opt)) {
                $import->{$prop} = (array) json_decode((string) file_get_contents($f), true);
            }
        }

        $plan = $import->plan(ReviewCsvImport::read($this->argument('file')));
        $r = $plan['report'];
        $this->line(sprintf('%d rows: %d video reviews, %d text reviews, %d duplicates left out, %d skipped.', $r['rows'], $r['videos'], $r['reviews'], $r['duplicates'], count($r['skipped'])));
        $this->line('Sources: '.json_encode($r['sources']));
        $this->line(sprintf('Ratings guessed as 5: %d. Without a date: %d. Without a name ("Traveller"): %d. Linked to a trip by name: %d.', count($r['rating_guessed']), $r['no_date'], $r['no_name'], $r['trip_linked']));
        foreach ($r['skipped'] as $s) {
            $this->warn('skipped '.$s);
        }
        $this->line('Trip names that match no trip here (top 12): '.json_encode(array_slice($r['trip_unmatched'], 0, 12, true), JSON_UNESCAPED_UNICODE));

        if ($this->option('dry-run')) {
            $this->info('Dry run: nothing was changed.');

            return self::SUCCESS;
        }

        $done = $import->run($plan);
        $this->info('Removed '.json_encode($done['removed']).'; created '.json_encode($done['created']).'; thumbnails '.json_encode(['new' => $done['thumbnails']['new'], 'reused' => $done['thumbnails']['reused'], 'failed' => count($done['thumbnails']['failed'])]));
        foreach ($done['thumbnails']['failed'] as $u) {
            $this->warn('thumbnail not loaded: '.$u);
        }

        return self::SUCCESS;
    }
}
