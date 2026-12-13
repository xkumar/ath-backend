<?php

namespace Tests\Feature;

use App\Models\Trip;
use App\Models\User;
use App\Support\MediaImporter;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Resources\Media\Pages\EditMedia;
use Awcodes\Curator\Resources\Media\Pages\ListMedia;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private function media(array $attrs = []): Media
    {
        return Media::create($attrs + ['disk' => 'public', 'path' => 'x/mount-everest.jpg', 'name' => 'mount-everest', 'ext' => 'jpg', 'type' => 'image/jpeg', 'visibility' => 'public']);
    }

    public function test_alt_title_and_caption_are_the_same_by_default(): void
    {
        $fromName = $this->media();
        $this->assertSame(['Mount Everest', 'Mount Everest', 'Mount Everest', 'Mount Everest'], [$fromName->title, $fromName->alt, $fromName->caption, $fromName->description]);

        $fromTitle = $this->media(['path' => 'x/a.jpg', 'name' => 'a', 'title' => 'Sunset at Kala Patthar']);
        $this->assertSame(['Sunset at Kala Patthar', 'Sunset at Kala Patthar', 'Sunset at Kala Patthar', 'Sunset at Kala Patthar'], [$fromTitle->title, $fromTitle->alt, $fromTitle->caption, $fromTitle->description]);

        $own = $this->media(['path' => 'x/b.jpg', 'name' => 'b', 'title' => 'T', 'alt' => 'A', 'caption' => 'C']);   // explicit wording is kept
        $this->assertSame(['T', 'A', 'C'], [$own->title, $own->alt, $own->caption]);
    }

    public function test_editing_the_title_updates_alt_and_caption_until_the_switch_is_turned_off(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $m = $this->media();

        Livewire::test(ListMedia::class)->assertSuccessful();
        $page = Livewire::test(EditMedia::class, ['record' => $m->id])->assertSuccessful()
            ->fillForm(['title' => 'New wording'])->assertFormSet(['alt' => 'New wording', 'caption' => 'New wording', 'description' => 'New wording', 'same_text' => true]);
        $page->fillForm(['same_text' => false, 'alt' => 'Different alt'])->call('save')->assertHasNoFormErrors();

        $m->refresh();
        $this->assertSame(['New wording', 'Different alt'], [$m->title, $m->alt]);
    }

    public function test_trip_images_come_from_the_library_in_the_chosen_order(): void
    {
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::first();
        [$a, $b, $c] = [$this->media(['path' => 'x/1.jpg', 'name' => '1']), $this->media(['path' => 'x/2.jpg', 'name' => '2']), $this->media(['path' => 'x/3.jpg', 'name' => '3'])];
        $trip->galleryMedia()->sync([$c->id => ['sort' => 0, 'role' => 'hero'], $a->id => ['sort' => 1, 'role' => 'gallery'], $b->id => ['sort' => 2, 'role' => 'gallery']]);
        $trip->update(['card_image_id' => $b->id]);

        $data = $this->getJson('/api/trips/'.$trip->slug)->assertOk()->json('data');
        $this->assertSame([$c->url, $a->url, $b->url], array_column($data['gallery'], 'url'));
        $this->assertSame('3', $data['gallery'][0]['alt']);
    }

    public function test_clicking_an_image_opens_a_popup_with_its_details_and_selection_is_a_separate_mode(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $m = $this->media();

        $page = Livewire::test(\App\Filament\Curator\ListMedia::class)->assertSuccessful()
            ->assertSee('Select multiple images')->assertSeeHtml("mountTableAction('edit', '{$m->id}')")->assertDontSeeHtml('role="checkbox"');

        $page->callAction('select-multiple')->assertSee('Cancel selection')->assertSeeHtml('role="checkbox"')->assertDontSeeHtml("mountTableAction('edit'");
        $page->callAction('select-multiple')->assertSeeHtml("mountTableAction('edit', '{$m->id}')");
    }

    public function test_popup_saves_the_text_and_arrows_switch_between_images(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $a = $this->media();
        $b = $this->media(['path' => 'x/b.jpg', 'name' => 'b']);

        Livewire::test(\App\Filament\Curator\ListMedia::class)
            ->callTableAction('edit', (string) $a->id, ['same_text' => true, 'title' => 'Everest at dawn', 'alt' => 'Everest at dawn', 'caption' => 'Everest at dawn', 'description' => 'Everest at dawn'])
            ->assertHasNoTableActionErrors();
        $a->refresh();
        $this->assertSame(['Everest at dawn', 'Everest at dawn', 'Everest at dawn', 'Everest at dawn'], [$a->title, $a->alt, $a->caption, $a->description]);

        $page = Livewire::test(\App\Filament\Curator\ListMedia::class)->call('mountTableAction', 'edit', (string) $a->id);
        $this->assertCount(1, $page->get('mountedActions'));                            // the pop-up really opens
        $this->assertNull($page->instance()->getTable()->getRecordAction($a));          // the card is not wrapped in a second button
        $this->assertNull($page->instance()->getMountedAction()->getUrl());           // not a link to the edit page
        $this->assertSame((string) $a->id, $page->get('mountedActions')[0]['context']['recordKey']);
        $page->call('goToMedia', (string) $b->id);                                    // the Next / Previous arrows
        $this->assertSame((string) $b->id, $page->get('mountedActions')[0]['context']['recordKey']);
    }

    public function test_the_library_grows_with_a_load_more_button_instead_of_page_numbers(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Media::query()->delete();
        foreach (range(1, 30) as $n) {
            $this->media(['path' => "x/p$n.jpg", 'name' => "p$n", 'title' => "Pic $n"]);
        }

        $page = Livewire::test(\App\Filament\Curator\ListMedia::class)
            ->assertSee('Showing 24 of 30')->assertSee('Load more')
            ->call('loadMore')
            ->assertSee('Showing 30 of 30')->assertDontSee('Load more');

        $page->set('tableSearch', 'Pic 7')->assertSet('loaded', 24)->assertSee('Showing 3 of 3');
    }

    public function test_files_dropped_on_the_page_are_saved_in_the_month_folder_and_duplicates_are_skipped(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Storage::fake('public');
        MediaImporter::reset();
        $before = Media::count();

        $a = UploadedFile::fake()->image('Sunrise View.jpg', 40, 30);
        $same = UploadedFile::fake()->createWithContent('copy.jpg', file_get_contents($a->getPathname()));
        $pdf = UploadedFile::fake()->create('notes.exe', 10, 'application/x-msdownload');

        Livewire::test(\App\Filament\Curator\ListMedia::class)
            ->set('dropped', [$a, $same, $pdf])
            ->call('saveDropped')
            ->assertSet('dropped', []);

        $this->assertSame($before + 1, Media::count());
        $m = Media::where('path', 'like', now()->format('Y/m').'/sunrise-view%')->firstOrFail();
        Storage::disk('public')->assertExists($m->path);
        $this->assertSame(40, $m->width);
    }
}
