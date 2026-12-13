<?php

namespace Tests\Feature;

use App\Filament\Curator\ListMedia;
use App\Filament\Resources\FormSubmissions\Pages\ListFormSubmissions;
use App\Models\User;
use App\Payments\InvalidCallback;
use App\Payments\MockGateway;
use App\Support\MediaImporter;
use App\Support\TripImport\ImageFetcher;
use Awcodes\Curator\Models\Media;
use Database\Seeders\ReferenceDataSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_mock_bank_cannot_confirm_a_payment_on_the_live_site(): void
    {
        $data = ['reference' => 'ABC', 'status' => 'paid', 'amount_cents' => 100, 'signature' => MockGateway::sign('ABC', 'paid', 100)];
        $request = Request::create('/api/payments/callback', 'POST', $data);
        $this->assertSame('ABC', (new MockGateway)->parseCallback($request)->reference);

        $this->app['env'] = 'production';
        $this->expectException(InvalidCallback::class);
        (new MockGateway)->parseCallback($request);
    }

    public function test_an_exported_answer_cannot_run_as_a_formula(): void
    {
        foreach (['=HYPERLINK("http://x")', '@SUM(A1)', '+1+cmd|x', '-2+3*A1', "\t=1"] as $bad) {
            $this->assertSame("'".$bad, ListFormSubmissions::cell($bad));
        }
        foreach (['+977 (1) 400-1234', '-5', 'Sam', 'a=b', ''] as $fine) {
            $this->assertSame($fine, ListFormSubmissions::cell($fine));
        }
    }

    public function test_a_redirect_away_from_the_old_site_is_refused(): void
    {
        $check = ImageFetcher::redirects()['allow_redirects']['on_redirect'];
        $check(null, null, 'https://cdn.acethehimalaya.com/a.jpg');

        $this->expectException(\RuntimeException::class);
        $check(null, null, 'http://127.0.0.1/a.jpg');
    }

    public function test_the_admin_sends_security_headers(): void
    {
        $this->get('/admin/login')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_visitors_address_is_believed_only_from_a_trusted_server(): void
    {
        Route::get('/__ip', fn () => request()->ip());
        $ip = fn (string $sender) => $this->call('GET', '/__ip', server: ['REMOTE_ADDR' => $sender, 'HTTP_X_FORWARDED_FOR' => '198.51.100.5'])->getContent();

        config(['app.trusted_proxies' => '127.0.0.1, 203.0.113.9']);
        $this->assertSame('198.51.100.5', $ip('203.0.113.9'));
        $this->assertSame('192.0.2.44', $ip('192.0.2.44'));

        config(['app.trusted_proxies' => '*']);
        $this->assertSame('198.51.100.5', $ip('192.0.2.44'));
    }

    public function test_a_dropped_file_is_stored_by_what_it_contains_not_by_its_name(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        MediaImporter::reset();
        $this->seed(ReferenceDataSeeder::class);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('admin');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        Livewire::test(ListMedia::class)
            ->set('dropped', [UploadedFile::fake()->createWithContent('page.html', $png.'<script>alert(1)</script>')])
            ->call('saveDropped');

        $media = Media::latest('id')->firstOrFail();
        $this->assertStringContainsString('page', $media->path);
        $this->assertSame('png', $media->ext);
        $this->assertStringEndsWith('.png', $media->path);
    }
}
