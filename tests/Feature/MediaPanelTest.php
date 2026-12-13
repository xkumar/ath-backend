<?php

namespace Tests\Feature;

use App\Filament\Curator\MediaPanel;
use App\Models\User;
use Awcodes\Curator\Models\Media;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MediaPanelTest extends TestCase
{
    use RefreshDatabase;

    private function media(string $name, ?string $dir): Media
    {
        return Media::create(['disk' => 'public', 'directory' => $dir, 'visibility' => 'public', 'name' => $name, 'path' => ($dir ? $dir.'/' : '').$name.'.jpg', 'ext' => 'jpg', 'type' => 'image/jpeg', 'width' => 10, 'height' => 10, 'size' => 100]);
    }

    private function settings(array $over = []): array
    {
        return $over + ['acceptedFileTypes' => ['image/*'], 'defaultSort' => 'desc', 'directory' => null, 'diskName' => 'public', 'isLimitedToDirectory' => false, 'isTenantAware' => false,
            'isMultiple' => true, 'maxItems' => null, 'maxSize' => null, 'minSize' => null, 'pathGenerator' => null, 'rules' => [], 'selected' => [], 'shouldPreserveFilenames' => false,
            'statePath' => 'data.galleryMedia', 'visibility' => 'public', 'imageCropAspectRatio' => null, 'imageResizeMode' => null, 'imageResizeTargetWidth' => null, 'imageResizeTargetHeight' => null,
            'tenantOwnershipRelationshipName' => null];
    }

    public function test_the_add_photos_pop_up_lists_every_file_at_once_and_not_a_list_of_folders(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $this->media('top', null);
        $this->media('in-ebc', 'imports/ebc');
        $this->media('in-blog', 'blog');

        $t = Livewire::test(MediaPanel::class, ['settings' => $this->settings()]);

        $names = array_column($t->get('files'), 'name');   // (the site's own seeded pictures are in the list too)
        foreach (['top', 'in-ebc', 'in-blog'] as $n) {
            $this->assertContains($n, $names, "$n is listed");   // files in folders are listed as well as those at the top
        }
        $this->assertSame(Media::count(), $t->get('mediaCount'));   // the whole library, not one folder
        $this->assertEmpty($t->get('subDirectories'));
    }

    public function test_a_picker_limited_to_one_folder_still_keeps_to_that_folder(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $this->media('top', null);
        $this->media('in-blog', 'blog');
        $this->media('in-ebc', 'imports/ebc');

        $t = Livewire::test(MediaPanel::class, ['settings' => $this->settings(['directory' => 'blog', 'isLimitedToDirectory' => true])]);

        $this->assertSame(['in-blog'], array_column($t->get('files'), 'name'));
    }

    public function test_the_pop_up_has_an_upload_tab_and_a_media_library_tab(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $this->media('top', null);

        Livewire::test(MediaPanel::class, ['settings' => $this->settings()])
            ->assertSet('tab', 'library')
            ->assertSee('Upload files')->assertSee('Media library');
    }
}
