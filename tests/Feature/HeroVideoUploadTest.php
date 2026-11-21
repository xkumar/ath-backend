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

    public function test_a_hero_video_of_15_mb_can_be_uploaded_and_saved(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        HomepageSection::query()->delete();
        $s = HomepageSection::create(['type' => 'hero', 'sort' => 1, 'is_active' => true, 'data' => ['title' => 'Hero']]);

        Livewire::test(\App\Filament\Resources\HomepageSections\Pages\EditHomepageSection::class, ['record' => $s->id])
            ->fillForm(['data.video' => UploadedFile::fake()->create('hero.mp4', 15000, 'video/mp4')])   // 15 MB: more than Livewire's own 12 MB default
            ->call('save')->assertHasNoFormErrors();

        $this->assertNotEmpty($s->fresh()->data['video']);
        $this->assertSame(['required', 'file', 'max:25600'], config('livewire.temporary_file_upload.rules'));
    }

    public function test_the_local_php_settings_accept_the_largest_video(): void
    {
        $ini = parse_ini_file(base_path('../tools/php-dev/php.ini'));
        $bytes = fn (string $v) => (int) $v * 1024 * 1024;
        $this->assertGreaterThanOrEqual(25 * 1024 * 1024, $bytes($ini['upload_max_filesize']));
        $this->assertGreaterThan($bytes($ini['upload_max_filesize']), $bytes($ini['post_max_size']));
    }
}
