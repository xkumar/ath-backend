<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Destination;
use App\Support\MediaImporter;
use App\Support\TripImport\ImageFetcher;
use App\Support\TripImport\TripExtractor;
use App\Support\TripImport\TripImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Loads a trip exported by tools/extract_trip.py (a JSON file), or reads it straight from the current site (--url).
 * Safe to run again: the trip is found by slug and its content (itinerary, inclusions, FAQs...) is replaced. Departures are never touched.
 * The same import is behind the "Import from the current site" button on the Trips page of the admin, which saves a draft instead.
 */
class ImportTrip extends Command
{
    protected $signature = 'trips:import {file? : JSON file from tools/extract_trip.py} {--url= : address of a trip on the current site, instead of a file} {--activity=trekking-in-nepal} {--region=} {--provider=wetravel} {--destination= : destination name when the Country fact does not match one} {--draft : save it as a draft, not published}';

    protected $description = 'Import one trip from an extracted JSON file or from its page on the current site';

    public function handle(): int
    {
        if ($url = $this->option('url')) {
            $fetch = new ImageFetcher;
            $d = (new TripExtractor)->extract(Http::timeout(60)->get(TripExtractor::normalizeUrl($url))->throw()->body(), TripExtractor::normalizeUrl($url));
            $media = fn ($p, $alt) => $fetch->media($p, $alt);
        } else {
            $d = json_decode(file_get_contents($this->argument('file') ?: $this->fail('Give a JSON file or --url.')), true);
            $media = fn ($p, $alt) => MediaImporter::fromPath($p, $alt, true);
        }

        $destination = Destination::where('name', $this->option('destination') ?: ($d['facts']['Country']['value'] ?? null))->firstOrFail();
        $activity = Activity::where('slug', $this->option('activity'))->firstOrFail();

        $trip = (new TripImporter($media))->import($d, $destination, $activity, [
            'update' => true,
            'status' => $this->option('draft') ? 'draft' : 'published',
            'provider' => $this->option('provider'),
            'regions' => array_filter([$this->option('region')]),
        ]);

        $this->info('Imported "'.$trip->title.'"');

        return self::SUCCESS;
    }
}
