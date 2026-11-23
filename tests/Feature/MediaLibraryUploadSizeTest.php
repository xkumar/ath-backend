<?php

namespace Tests\Feature;

use Awcodes\Curator\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The media library takes files of up to 20 MB (MP4 videos included). */
class MediaLibraryUploadSizeTest extends TestCase
{
    use RefreshDatabase;

    private function mp4(int $kb): UploadedFile
    {
        return UploadedFile::fake()->createWithContent("clip-{$kb}.mp4", "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", $kb * 1024 - 24));
    }

    public function test_a_video_of_up_to_20_mb_is_accepted_and_a_bigger_one_is_not(): void
    {
        Storage::fake('public');
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');

        $this->assertSame(20480, \Awcodes\Curator\Facades\Curator::getMaxSize());

        Livewire::test(\Awcodes\Curator\Resources\Media\Pages\CreateMedia::class)->fillForm(['file' => $this->mp4(6000)])->call('create')->assertHasNoFormErrors();
        $this->assertSame(1, Media::where('ext', 'mp4')->count());

        Livewire::test(\Awcodes\Curator\Resources\Media\Pages\CreateMedia::class)->fillForm(['file' => $this->mp4(20000)])->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, Media::where('ext', 'mp4')->count());

        Livewire::test(\Awcodes\Curator\Resources\Media\Pages\CreateMedia::class)->fillForm(['file' => $this->mp4(21000)])->call('create')->assertHasFormErrors(['file']);
        $this->assertSame(2, Media::where('ext', 'mp4')->count());
    }

    public function test_a_video_shows_its_first_frame_in_the_grid_and_a_player_in_the_pop_up(): void
    {
        Storage::fake('public');
        $this->actingAs(\App\Models\User::factory()->create(['role' => 'admin']));
        \Filament\Facades\Filament::setCurrentPanel('admin');
        Livewire::test(\Awcodes\Curator\Resources\Media\Pages\CreateMedia::class)->fillForm(['file' => $this->mp4(1000)])->call('create')->assertHasNoFormErrors();
        $video = Media::where('ext', 'mp4')->firstOrFail();

        $list = Livewire::test(\Awcodes\Curator\Resources\Media\Pages\ListMedia::class);
        $list->assertSeeHtml($video->path.'#t=0.1" preload="metadata"');   // the card: first frame, not just an "MP4" label
        $list->assertSeeHtml('class="ath-play"');

        // the pop-up that opens on a click: a player
        $modal = view('curator.media-modal', ['getRecord' => fn () => $video, 'prev' => null, 'next' => null, 'total' => 0, 'position' => 1])->render();
        $this->assertStringContainsString($video->path.'" controls preload="metadata"', $modal);
        $this->assertStringNotContainsString('ath-file-icon', $modal);
    }
}
