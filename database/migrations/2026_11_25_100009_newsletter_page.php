<?php

use App\Models\Form;
use App\Models\Page;
use App\Support\MediaImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * The /newsletter/ page (template "Newsletter") and the "interests" question of the Newsletter sign-up form. The footer band of the
 * form keeps asking only for a name and an email; this page also lets people pick what they are interested in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($form = Form::where('slug', 'newsletter')->first()) {
            $fields = collect($form->fields);
            if (! $fields->contains('name', 'interests')) {
                $list = fn (array $items) => array_map(fn ($v) => ['value' => $v, 'label' => $v], $items);
                $new = ['id' => 'n4', 'name' => 'interests', 'label' => 'What are you interested in?', 'type' => 'checkboxes', 'required' => false, 'width' => 'full',
                    'options' => $list(['Nepal treks', 'Peak climbing', 'Bhutan', 'Tibet', 'Cultural tours', 'Luxury trips', 'Offers and deals'])];
                // after the email, before the hidden page address
                $at = $fields->search(fn ($f) => ($f['name'] ?? '') === 'email');
                $fields = $fields->values()->all();
                array_splice($fields, $at === false ? count($fields) : $at + 1, 0, [$new]);
                $form->update(['fields' => $fields]);
            }
            $form->update(['settings' => array_merge((array) $form->settings, [
                'success_title' => 'Thank you, {name}!',
                'success_message' => 'You are on the list. We will email you when there is something worth sharing.',
            ])]);
        }

        Storage::disk('public')->put('newsletter/hero.webp', File::get(database_path('seeders/data/newsletter/hero.webp')));
        $hero = MediaImporter::fromPath('newsletter/hero.webp', 'Sunrise over the peaks near Everest Base Camp');

        Page::firstOrCreate(['slug' => 'newsletter'], [
            'title' => 'Newsletter',
            'template' => 'newsletter',
            'status' => 'published',
            'seo' => ['title' => 'Newsletter | Ace the Himalaya', 'description' => 'Join the Ace the Himalaya newsletter for trek guides, first notice of new departures and seasonal offers.'],
            'sections' => [
                'hero_media_id' => $hero?->id,
                'gets_show' => true,
                'gets' => [
                    ['icon' => 'trip-altitude', 'title' => 'Trek guides and tips', 'text' => 'Seasons, altitude, gear and safety advice from our guides, plus the new articles from our blog.'],
                    ['icon' => 'ui-calendar', 'title' => 'New departures first', 'text' => 'Dates for new group departures, so you can plan before the popular ones fill.'],
                    ['icon' => 'ui-tag', 'title' => 'Seasonal offers', 'text' => 'Our offers when they start, with the dates they end.'],
                    ['icon' => 'ui-chat', 'title' => 'Stories from the trail', 'text' => 'Photos, videos and stories from travellers and from the guides who walk with them.'],
                ],
            ],
        ]);
    }

    public function down(): void
    {
        Page::where('slug', 'newsletter')->forceDelete();
    }
};
