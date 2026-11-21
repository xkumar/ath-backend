<?php

use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** The /legal-documents/ page (template "Legal documents") with the government documents and membership certificates of the current website (database/seeders/data/legal-documents.json and the pictures in data/legal). */
return new class extends Migration
{
    public function up(): void
    {
        $d = json_decode((string) file_get_contents(database_path('seeders/data/legal-documents.json')), true) ?: [];
        $ids = fn (array $docs) => collect($docs)->map(function ($x) {
            Storage::disk('public')->put('legal/'.$x['file'], File::get(database_path('seeders/data/legal/'.$x['file'])));

            return MediaImporter::fromPath('legal/'.$x['file'], $x['label'])?->id;
        })->filter()->values()->all();

        Page::firstOrCreate(['slug' => 'legal-documents'], [
            'title' => 'Legal Documents',
            'template' => 'legal-documents',
            'status' => 'published',
            'seo' => ['title' => 'Legal Documents | Ace the Himalaya', 'description' => 'Government licences, registrations and membership certificates of Ace the Himalaya Trekking Pvt. Ltd and Ace the Himalaya Tours and Travels Pvt. Ltd.'],
            'sections' => [
                'lead' => $d['lead'] ?? '', 'text' => $d['text'] ?? '',
                'groups' => [
                    ['heading' => 'Documents from Government Authorities', 'photo_ids' => $ids($d['gov'] ?? [])],
                    ['heading' => 'Membership Certificates', 'photo_ids' => $ids($d['mem'] ?? [])],
                ],
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'legal-documents')->forceDelete();
    }
};
