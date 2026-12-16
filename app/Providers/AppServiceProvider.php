<?php

namespace App\Providers;

use Awcodes\Curator\Models\Media;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Payments\Gateway::class, fn() => config('payments.gateway') === 'hbl' ? new \App\Payments\HblGateway : new \App\Payments\MockGateway);

        // Curator image URLs start with APP_URL (live app sits in /backend); signing and the route stay on "curator/..."
        $this->app->scoped(\Awcodes\Curator\Config\GlideManager::class, fn() => new class extends \Awcodes\Curator\Config\GlideManager {
            protected function buildSignedUrl(string $path, array $params): string
            {
                return rtrim((string) config('app.url'), '/') . parent::buildSignedUrl($path, $params);
            }
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The "add photos" pop-up lists every file in one grid (like the Media library) instead of a list of folders. Registered after the package booted.
        // every picture in the library carries a fingerprint of its file, so an import can tell it is already there
        Media::saving(function (Media $m) {
            if (blank($m->content_hash) && $m->path && ($disk = \Illuminate\Support\Facades\Storage::disk($m->disk ?: 'public'))->exists($m->path)) {
                $m->content_hash = sha1_file($disk->path($m->path));
            }
        });
        // files uploaded in the admin keep their own name as a slug (spaces become hyphens); a name that is taken gets -{time} added, nothing is overwritten
        \Awcodes\Curator\Facades\Curator::maxSize(20480);   // 20 MB per file in the media library (the default is 5 MB); Livewire's upload rule is 25 MB (config/livewire.php)
        \Awcodes\Curator\Facades\Curator::preserveFilenames();   // the Media library and the text editor's picture button
        \Awcodes\Curator\Components\Forms\CuratorPicker::configureUsing(fn($picker) => $picker->preserveFilenames());   // every "choose a picture" field and its upload pop-up
        $this->app->booted(fn() => \Livewire\Livewire::component('curator-panel', \App\Filament\Curator\MediaPanel::class));

        // Every rich text editor keeps its toolbar in view (under the top bar) while you scroll through a long text.
        \Filament\Forms\Components\RichEditor::configureUsing(fn(\Filament\Forms\Components\RichEditor $editor) => $editor->stickyToolbar()->plugins([new \App\Support\Editor\NofollowLinkPlugin]));

        // Checkout: a handful of attempts per address, so nobody can fill the bookings list with junk.
        RateLimiter::for('checkout', fn(Request $r) => Limit::perMinutes(10, 8)->by($r->ip()));

        // At most 6 form submissions per 10 minutes from one address, per form.
        RateLimiter::for('form-submit', fn(Request $r) => Limit::perMinutes(10, 6)->by($r->ip() . '|' . $r->route('slug')));

        // A saved menu is shown on the website at once (its copy there is cleared).
        foreach ([\Datlechin\FilamentMenuBuilder\Models\Menu::class, \Datlechin\FilamentMenuBuilder\Models\MenuItem::class, \Datlechin\FilamentMenuBuilder\Models\MenuLocation::class] as $menuModel) {
            $menuModel::saved(fn() => \App\Support\FrontendCache::menus());
            $menuModel::deleted(fn() => \App\Support\FrontendCache::menus());
        }

        // The rest of what the website shows: saving or deleting it refreshes the website too.
        // (Trips, pages, destinations, activities, regions, blog categories and home sections do this in their own models.)
        $cache = \App\Support\FrontendCache::class;
        foreach ([
            \App\Models\Post::class => fn () => $cache::post(),
            \App\Models\Author::class => fn () => $cache::author(),
            \App\Models\TeamMember::class => fn () => $cache::team(),
            \App\Models\Review::class => fn ($m) => $cache::review($m),
            \App\Models\VideoReview::class => fn ($m) => $cache::review($m),
            \App\Models\SeasonOffer::class => fn () => $cache::offer(),
            \App\Models\PromoCode::class => fn () => $cache::allTrips(),   // the booking form shows its promo code box only while a code can be used
            \App\Models\Form::class => fn () => $cache::forms(),
            \App\Models\Icon::class => fn () => $cache::icons(),
            \App\Models\Addon::class => fn () => $cache::allTrips(),
            \App\Models\TrustItem::class => fn () => $cache::content(),
            \App\Models\FaqGroup::class => fn () => $cache::content(),
            Media::class => fn () => $cache::content(),
        ] as $model => $refresh) {
            $model::saved($refresh);
            $model::deleted($refresh);
        }

        // Logging out of the admin also hides the website's admin bar.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Logout::class, fn () => \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Support\AdminBar::COOKIE)));

        // Trip PDFs: 10 downloads a minute from one address (the PDF is built once and kept, but each download is about 2 MB).
        RateLimiter::for('not-found', fn(Request $r) => Limit::perMinute(30)->by($r->ip()));
        RateLimiter::for('trip-pdf', fn(Request $r) => Limit::perMinute(10)->by($r->ip()));

        // Alt text, title, caption and description are the same by default: whichever is filled in first wins, else the file name.
        Media::creating(function (Media $m) {
            $text = $m->title ?: ($m->alt ?: ($m->caption ?: Str::of(pathinfo((string) ($m->name ?: $m->path), PATHINFO_FILENAME))->replace(['-', '_'], ' ')->squish()->title()->toString()));
            $m->title = $m->title ?: $text;
            $m->alt = $m->alt ?: $text;
            $m->caption = $m->caption ?: $text;
            $m->description = $m->description ?: $text;
        });

        //
    }
}
