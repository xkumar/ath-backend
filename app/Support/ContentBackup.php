<?php

namespace App\Support;

use App\Models\Trip;
use Illuminate\Support\Facades\Storage;

/**
 * A safety net for the lists edited as a whole in the trip form (FAQs, packing items, Good to know topics).
 * Before a list is replaced by something much smaller, the old rows are written to storage/app/content-backups
 * so they can be put back.
 */
class ContentBackup
{
    public static function keepIfShrinking(Trip $trip, string $what, array $oldRows, int $newCount): void
    {
        $old = count($oldRows);
        if ($old > 0 && $newCount < $old / 2) {
            Storage::disk('local')->put(
                "content-backups/trip-{$trip->id}-{$what}-".now()->format('Ymd-His').'.json',
                json_encode($oldRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            );
        }
    }
}
