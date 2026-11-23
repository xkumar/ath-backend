<?php

namespace Tests\Feature;

use App\Models\HomepageSection;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class HeroVideoUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_hero_video_can_be_chosen_from_the_media_library(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        HomepageSection::query()->delete();
        $s = HomepageSection::create(['type' => 'hero', 'sort' => 1, 'is_active' => true, 'data' => ['title' => 'Hero']]);
        $mp4 = fn (string $n) => UploadedFile::fake()->createWithContent($n, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 500000));
        foreach (['library-hero.mp4', 'library-phone.mp4'] as $n) {
            Livewire::test(\Awcodes\Curator\Resources\Media\Pages\CreateMedia::class)->fillForm(['file' => $mp4($n)])->call('create')->assertHasNoFormErrors();
        }
        $big = \Awcodes\Curator\Models\Media::where('name', 'library-hero')->firstOrFail();
        $small = \Awcodes\Curator\Models\Media::where('name', 'library-phone')->firstOrFail();

        // the form has the two pickers and no upload field; a chosen video loads back into its picker
        $s->update(['data' => ['title' => 'Hero', 'video_media' => $big->id, 'video_mobile_media' => $small->id]]);
        $picker = Livewire::test(\App\Filament\Resources\HomepageSections\Pages\EditHomepageSection::class, ['record' => $s->id]);
        $picker->assertFormFieldExists('data.video_media')->assertFormFieldExists('data.video_mobile_media')->assertFormFieldDoesNotExist('data.video')->assertFormFieldDoesNotExist('data.video_mobile')   // no upload fields: the video comes from the library
            ->call('save')->assertHasNoFormErrors();
        $this->assertMatchesRegularExpression('~<video\s+src="[^"]*'.preg_quote($big->path, '~').'"\s+controls~', $picker->html());   // the chosen video shows a player, not just a film icon
        $data = $s->fresh()->data;
        $this->assertSame($big->id, $data['video_media'], 'saving the form keeps the chosen video');
        $this->assertSame($small->id, $data['video_mobile_media']);
        $s->update(['data' => $data = array_merge($data, ['video' => 'home/uploaded.mp4'])]);   // a video uploaded earlier

        // the home page uses the library videos instead of the uploaded one
        $hero = $this->getJson('/api/home')->json('data.hero');
        $this->assertSame($big->url, $hero['video']);
        $this->assertSame($small->url, $hero['video_mobile']);

        // a video uploaded before the upload fields were removed still plays until one is chosen from the library
        $s->update(['data' => array_merge($data, ['video_media' => null, 'video_mobile_media' => null])]);
        $hero = $this->getJson('/api/home')->json('data.hero');
        $this->assertStringContainsString('home/uploaded.mp4', $hero['video']);
        $this->assertNull($hero['video_mobile']);
    }

    public function test_the_local_php_settings_accept_the_largest_video(): void
    {
        $ini = parse_ini_file(base_path('../tools/php-dev/php.ini'));
        $bytes = fn (string $v) => (int) $v * 1024 * 1024;
        $this->assertGreaterThanOrEqual(25 * 1024 * 1024, $bytes($ini['upload_max_filesize']));
        $this->assertGreaterThan($bytes($ini['upload_max_filesize']), $bytes($ini['post_max_size']));
    }
}
