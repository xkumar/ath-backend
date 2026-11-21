<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\Trip;
use App\Support\MediaImporter;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** media:tidy merges identical pictures and files every picture under year/month, and nothing that used a picture loses it. */
class MediaTidyTest extends TestCase
{
    use RefreshDatabase;

    private function picture(string $path, string $tint): Media
    {
        Storage::disk('public')->put($path, UploadedFile::fake()->image('x.jpg', 40, 30)->getContent().$tint);

        return MediaImporter::fromPath($path, 'Test');
    }

    protected function setUp(): void
    {
        parent::setUp();
        MediaImporter::reset();
    }

    public function test_copies_are_merged_pictures_move_to_their_month_and_every_use_follows(): void
    {
        Storage::fake('public');
        $this->seed([ReferenceDataSeeder::class, TestDataSeeder::class]);
        $trip = Trip::first();
        Media::query()->delete();   // only the pictures of this test are in the library

        $a = $this->picture('imports/ebc/Scott-and-Group.jpg', 'a');
        DB::table('curator')->where('id', $a->id)->update(['content_hash' => null]);   // as in a library from before the fingerprints: the importer cannot tell the next one is a copy
        $copy = $this->picture('imports/other-trip/scott and group.jpg', 'a');       // the same file under another name
        DB::table('curator')->where('id', $a->id)->update(['content_hash' => $copy->content_hash]);
        $other = $this->picture('imports/ebc/Namche.jpg', 'b');
        $this->assertSame($a->content_hash, $copy->fresh()->content_hash);
        $this->assertNotSame($a->id, $copy->id);

        // things that use the copy: a column, a list inside a column, the pivot and the JSON of a page
        $trip->update(['card_image_id' => $copy->id]);
        $day = $trip->itineraryDays()->create(['day_no' => 1, 'title' => 'D', 'photo_ids' => [$a->id, $copy->id, $other->id]]);
        $trip->galleryMedia()->sync([$copy->id, $other->id]);
        $page = Page::create(['title' => 'Awards', 'slug' => 'awards-test', 'template' => 'default', 'status' => 'published', 'sections' => ['hero_media_id' => $copy->id, 'items' => [['logo' => $copy->id], ['logo' => $other->id]], 'seats' => $copy->id]]);
        $post = Post::create(['title' => 'P', 'slug' => 'p-test', 'excerpt' => 'x', 'body' => '<img src="/storage/imports/ebc/Namche.jpg"><img src="/storage/imports/ebc/Scott-and-Group.jpg"><img src="/storage/blog/p-test/Loose%20Picture.jpg"><img src="/storage/blog/p-test/scott-copy.jpg">', 'status' => 'published', 'published_at' => '2024-03-09 10:00:00']);
        Storage::disk('public')->put('blog/p-test/Loose Picture.jpg', UploadedFile::fake()->image('x.jpg', 20, 20)->getContent().'zzz');   // only in the post, not in the library
        Storage::disk('public')->put('blog/p-test/scott-copy.jpg', Storage::disk('public')->get('imports/ebc/Scott-and-Group.jpg'));        // the same picture as a library entry

        $dates = tempnam(sys_get_temp_dir(), 'dates').'.json';
        file_put_contents($dates, json_encode(['scott-and-group.jpg' => '2022/08', 'namche.jpg' => '2023/01']));
        $before = Media::count();

        $this->artisan('media:tidy', ['--dates' => $dates, '--dry-run' => true])->assertSuccessful();
        $this->assertSame($before, Media::count());                                   // a dry run changes nothing
        Storage::disk('public')->assertExists('imports/ebc/Scott-and-Group.jpg');

        $this->artisan('media:tidy', ['--dates' => $dates])->assertSuccessful();

        // merged: one entry for the scott picture, in the month of the old site, under a clean name
        $this->assertSame($before - 1, Media::count());
        $keep = Media::where('content_hash', $a->content_hash)->sole();
        $this->assertSame('2022/08/scott-and-group.jpg', $keep->path);
        $this->assertSame('2022/08', $keep->directory);
        Storage::disk('public')->assertExists('2022/08/scott-and-group.jpg');
        Storage::disk('public')->assertMissing('imports/ebc/Scott-and-Group.jpg');
        Storage::disk('public')->assertMissing('imports/other-trip/scott and group.jpg');
        $this->assertSame('2023/01/namche.jpg', $other->fresh()->path);

        // everything that used the copy uses the picture that stayed
        $this->assertSame($keep->id, $trip->fresh()->card_image_id);
        $this->assertSame([$keep->id, $other->id], $day->fresh()->photo_ids);              // both entries of the list became one
        $this->assertEqualsCanonicalizing([$keep->id, $other->id], $trip->galleryMedia()->pluck('curator.id')->all());
        $s = $page->fresh()->sections;
        $this->assertSame($keep->id, $s['hero_media_id']);
        $this->assertSame($keep->id, $s['items'][0]['logo']);
        $this->assertSame($other->id, $s['items'][1]['logo']);
        $this->assertSame($copy->id, $s['seats']);                                      // a number under a key that is not about pictures is left alone

        // the post shows the pictures at their new addresses
        $this->assertSame('<img src="/storage/2023/01/namche.jpg"><img src="/storage/2022/08/scott-and-group.jpg"><img src="/storage/2024/03/loose-picture.jpg"><img src="/storage/2022/08/scott-and-group.jpg">', $post->fresh()->body);
        Storage::disk('public')->assertExists('2024/03/loose-picture.jpg');   // a picture only the post shows: moved into the month of the post
        Storage::disk('public')->assertMissing('blog/p-test/scott-copy.jpg');  // a copy of a library picture: the post uses the library's
        $this->assertDirectoryDoesNotExist(Storage::disk('public')->path('imports'));    // the old folders are gone
    }

    public function test_a_picture_without_a_known_month_goes_into_the_month_it_was_added(): void
    {
        Storage::fake('public');
        Media::query()->delete();
        $m = $this->picture('team/Raj Photo.webp', 'c');
        DB::table('curator')->where('id', $m->id)->update(['created_at' => '2026-11-05 10:00:00']);

        $this->artisan('media:tidy')->assertSuccessful();

        $this->assertSame('2026/11/raj-photo.webp', $m->fresh()->path);
        Storage::disk('public')->assertExists('2026/11/raj-photo.webp');
    }
}
