<?php

use App\Models\Page;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

/**
 * The /terms-and-conditions/ page (template "Policy page", designed in docs/mockups/terms.html): the wording of the current website,
 * kept as it is, with the flood notice above it and a box at the end.
 */
return new class extends Migration
{
    public function up(): void
    {
        $d = json_decode(File::get(database_path('seeders/data/terms-and-conditions.json')), true);
        $body = collect($d['sections'])->map(fn ($s) => '<h2>'.e($s['title']).'</h2>'.$s['html'])->implode('');

        Page::firstOrCreate(['slug' => 'terms-and-conditions'], [
            'title' => 'Terms and Conditions',
            'template' => 'policy',
            'status' => 'published',
            'seo' => ['title' => 'Terms and Conditions | Ace the Himalaya', 'description' => 'Booking terms for Ace the Himalaya trips: deposits, payments, cancellation and refunds, rescheduling, visas, insurance and liability.'],
            'sections' => [
                'updated' => '<p>Last updated 13 August 2026 · applies to bookings made on or after this date</p>',
                'notice_title' => $d['notice_title'],
                'notice' => $d['notice'],
                'body' => $body,
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'terms-and-conditions')->forceDelete();
    }
};
