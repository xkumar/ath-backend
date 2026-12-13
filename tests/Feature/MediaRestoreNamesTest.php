<?php

namespace Tests\Feature;

use App\Filament\Curator\ListMedia;
use App\Models\Post;
use App\Models\User;
use App\Support\OriginalName;
use App\Support\TripImport\ImageFetcher;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaRestoreNamesTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_names_are_kept_and_unsafe_ones_refused(): void
    {
        $this->assertSame('2022/09/Taking-in_View.JPG', ImageFetcher::targetPath('https://www.acethehimalaya.com/wp-content/uploads/2022/09/Taking-in_View.JPG'));
        $this->assertSame('2022/09/My Photo.jpg', OriginalName::uploadPath('https://x.com/wp-content/uploads/2022/09/My%20Photo.jpg'));
        $this->assertNull(OriginalName::fromUrl('https://x.com/wp-content/uploads/2022/09/shell.php'));
        $this->assertNull(OriginalName::fromUrl('https://x.com/wp-content/uploads/2022/09/%2e%2e%2f.htaccess'));
    }

    public function test_the_command_renames_files_back_and_updates_the_texts(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('2022/09/img-1719.jpg', 'one');
        $m = Media::create(['disk' => 'public', 'directory' => '2022/09', 'visibility' => 'public', 'name' => 'img-1719', 'path' => '2022/09/img-1719.jpg', 'ext' => 'jpg', 'type' => 'image/jpeg']);
        $m->forceFill(['source_url' => 'https://www.acethehimalaya.com/wp-content/uploads/2022/09/IMG_1719.jpg'])->saveQuietly();
        DB::table('settings')->insert(['key' => 'rename-check', 'value' => json_encode(['html' => '<img src="/storage/2022/09/img-1719.jpg">']), 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('media:restore-names', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('public')->assertExists('2022/09/img-1719.jpg');
        $this->assertSame('2022/09/img-1719.jpg', $m->fresh()->path);

        $this->artisan('media:restore-names')->assertSuccessful();
        $this->assertContains('2022/09/IMG_1719.jpg', Storage::disk('public')->allFiles());
        $this->assertSame(['2022/09/IMG_1719.jpg', 'IMG_1719'], [$m->fresh()->path, $m->fresh()->name]);
        $this->assertStringContainsString('IMG_1719.jpg', str_replace('\\/', '/', (string) DB::table('settings')->where('key', 'rename-check')->value('value')));
    }

    public function test_a_blog_post_keeps_showing_its_picture_even_after_a_run_that_stopped_halfway(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        // as it is after a stop between the rename and the texts: the file has its old name back, the post still has the other one
        Storage::disk('public')->put('2022/09/IMG_1719.jpg', 'one');
        Storage::disk('local')->put('media-restore-names.json', json_encode(['2022/09/img-1719.jpg' => '2022/09/IMG_1719.jpg']));
        $post = Post::create(['title' => 'Rename check', 'slug' => 'rename-check', 'status' => 'published', 'body' => '<p><img src="/storage/2022/09/img-1719.jpg" alt="x"></p>']);

        $this->artisan('media:restore-names')->assertSuccessful();

        $this->assertStringContainsString('/storage/2022/09/IMG_1719.jpg', $post->fresh()->body);
    }

    public function test_the_button_in_the_media_library_renames_imported_pictures_only(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('2022/09/img-1719.jpg', 'one');
        Storage::disk('public')->put('2022/09/my-upload.jpg', 'two');
        $make = fn (string $name) => Media::create(['disk' => 'public', 'directory' => '2022/09', 'visibility' => 'public', 'name' => $name, 'path' => "2022/09/$name.jpg", 'ext' => 'jpg', 'type' => 'image/jpeg']);
        $old = $make('img-1719');
        $old->forceFill(['source_url' => 'https://www.acethehimalaya.com/wp-content/uploads/2022/09/IMG_1719.jpg'])->saveQuietly();
        $own = $make('my-upload');

        Livewire::test(ListMedia::class)
            ->mountAction('restore-original-names')
            ->assertActionMounted('restore-original-names')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('2022/09/IMG_1719.jpg', $old->fresh()->path);
        $this->assertSame('2022/09/my-upload.jpg', $own->fresh()->path);
    }
}
