<?php

namespace Tests\Feature;

use App\Support\MediaImporter;
use App\Support\MonthPathGenerator;
use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Imports put a picture in the library once: a picture that is already there is reused, whatever its name or folder. */
class MediaImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MediaImporter::reset();
    }

    private function file(string $path, int $w = 40, int $h = 30, string $color = 'red'): void
    {
        $f = UploadedFile::fake()->image('x.jpg', $w, $h);
        Storage::disk('public')->put($path, $f->getContent().$color);   // the colour makes the bytes differ
    }

    public function test_a_new_picture_is_registered_with_its_fingerprint(): void
    {
        Storage::fake('public');
        $base = Media::count();
        $this->file('2023/05/kala-patthar.jpg');

        $m = MediaImporter::fromPath('2023/05/kala-patthar.jpg', 'Kala Patthar');

        $this->assertSame('2023/05', $m->directory);
        $this->assertSame(sha1_file(Storage::disk('public')->path('2023/05/kala-patthar.jpg')), $m->fresh()->content_hash);
        $this->assertSame($base + 1, Media::count());
    }

    public function test_the_same_picture_under_another_name_is_not_added_again(): void
    {
        Storage::fake('public');
        $base = Media::count();
        $this->file('2023/05/kala-patthar.jpg');
        $first = MediaImporter::fromPath('2023/05/kala-patthar.jpg', 'Kala Patthar');

        $this->file('2024/01/kalapatthar-copy.jpg');   // the very same bytes, another name and month
        $second = MediaImporter::fromPath('2024/01/kalapatthar-copy.jpg', 'Kala Patthar again', true);

        $this->assertSame($first->id, $second->id);                                   // the existing picture is used
        $this->assertSame($base + 1, Media::count());                                  // no second entry
        Storage::disk('public')->assertMissing('2024/01/kalapatthar-copy.jpg');         // and the copy that came with the import is gone
        Storage::disk('public')->assertExists('2023/05/kala-patthar.jpg');
        $this->assertSame($first->id, MediaImporter::fromPath('2024/01/kalapatthar-copy.jpg', null, true)->id);   // asked for again in the same run: still resolves
    }

    public function test_a_different_picture_with_the_same_name_is_a_new_entry(): void
    {
        Storage::fake('public');
        $base = Media::count();
        $this->file('2023/05/summit.jpg', 40, 30);
        $this->file('2023/05/summit-1.jpg', 50, 30, 'blue');

        $a = MediaImporter::fromPath('2023/05/summit.jpg');
        $b = MediaImporter::fromPath('2023/05/summit-1.jpg', null, true);

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame($base + 2, Media::count());
        Storage::disk('public')->assertExists('2023/05/summit-1.jpg');
    }

    public function test_without_the_drop_option_a_known_picture_is_reused_but_its_file_stays(): void
    {
        Storage::fake('public');
        $this->file('site/a.jpg');
        $this->file('site/b.jpg');   // identical bytes
        $a = MediaImporter::fromPath('site/a.jpg');
        $b = MediaImporter::fromPath('site/b.jpg');

        $this->assertSame($a->id, $b->id);
        Storage::disk('public')->assertExists('site/b.jpg');   // files that ship with the site are never deleted
    }

    public function test_pictures_uploaded_in_the_admin_go_into_a_year_month_folder(): void
    {
        $this->assertSame(now()->format('Y/m'), (new MonthPathGenerator)->getPath());
        $this->assertSame('uploads/'.now()->format('Y/m'), (new MonthPathGenerator)->getPath('uploads'));
        $this->assertSame(MonthPathGenerator::class, config('curator.path_generator'));
    }

    public function test_importing_a_post_uses_the_picture_that_is_already_in_the_library(): void
    {
        Storage::fake('public');
        $this->file('2022/08/dhaulagiri.jpg');
        $existing = MediaImporter::fromPath('2022/08/dhaulagiri.jpg', 'Dhaulagiri');
        $this->file('2026/10/new-name-for-the-same-picture.jpg');   // the same picture, as the extractor would bring it
        $base = Media::count();

        $json = tempnam(sys_get_temp_dir(), 'post').'.json';
        file_put_contents($json, json_encode([
            'slug' => 'best-seasons', 'title' => 'Best seasons', 'excerpt' => 'x', 'body' => '<p>Text</p>', 'category' => null,
            'published_at' => '2026-10-01T08:00:00+00:00', 'updated_at' => '2026-10-02T08:00:00+00:00',
            'featured' => ['path' => '/storage/2026/10/new-name-for-the-same-picture.jpg', 'alt' => 'Seasons', 'width' => 40, 'height' => 30],
            'seo' => ['title' => 'Best seasons', 'description' => 'x'],
        ]));
        $this->artisan('posts:import', ['json' => $json])->assertSuccessful();

        $this->assertSame($existing->id, \App\Models\Post::where('slug', 'best-seasons')->value('featured_media_id'));
        $this->assertSame($base, Media::count());   // no second entry for the same picture
        Storage::disk('public')->assertMissing('2026/10/new-name-for-the-same-picture.jpg');
    }
}
