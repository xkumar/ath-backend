<?php

namespace App\Providers\Filament;

use App\Models\Activity;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Region;
use App\Models\TeamMember;
use App\Models\Trip;
use Awcodes\Curator\CuratorPlugin;
use Datlechin\FilamentMenuBuilder\FilamentMenuBuilderPlugin;
use Datlechin\FilamentMenuBuilder\ItemTypes\LinkItemType;
use Datlechin\FilamentMenuBuilder\ItemTypes\ModelItemType;
use Datlechin\FilamentMenuBuilder\ItemTypes\TextItemType;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            // an image chosen from the media library gets its caption typed after it in the text editor (see the view)
            ->renderHook(\Filament\View\PanelsRenderHook::BODY_END, fn () => view('filament.editor-image-caption'))
            ->login()
            // the user menu (top right) gets "Profile": name, email and a new password for the person who is signed in
            ->profile()
            ->brandName('Ace the Himalaya')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                \App\Filament\Widgets\FormStats::class,
                \App\Filament\Widgets\LatestEntries::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // sidebar order: Trips & Places first, the rest as they were
            ->navigationGroups(['Trips & Places', 'Website', 'Bookings', 'Forms', 'Reviews & Trust', 'Offers & Pricing'])
            ->plugin(CuratorPlugin::make())
            ->plugin(
                FilamentMenuBuilderPlugin::make()
                    ->navigationLabel('Menus')
                    ->navigationGroup('Website')
                    ->navigationSort(7)
                    ->addLocations([
                        'header' => 'Header (main menu)',
                        'footer-destinations' => 'Footer: Destinations',
                        'footer-activities' => 'Footer: Main Activities',
                        'footer-company' => 'Footer: Company',
                        'footer-useful' => 'Footer: Useful Links',
                    ])
                    ->maxDepth(2)
                    ->addMenuItemFields([
                        \Filament\Forms\Components\TextInput::make('data.days')->label('Duration label')->placeholder('14 Days')
                            ->helperText('Shown after the title in the header menu (e.g. "Everest Base Camp Trek - 14 Days"). Trip items fill this in automatically.'),
                    ])
                    ->itemTypes([
                        LinkItemType::make()->label('Custom link'),
                        TextItemType::make()->label('Heading (no link)'),
                        ModelItemType::make(Page::class)->label('Page')->titleAttribute('title'),
                        ModelItemType::make(Trip::class)->label('Trip')->titleAttribute('title'),
                        ModelItemType::make(Destination::class)->label('Destination')->titleAttribute('name'),
                        ModelItemType::make(Activity::class)->label('Activity listing')->titleAttribute('name'),
                        ModelItemType::make(Region::class)->label('Region')->titleAttribute('name'),
                        ModelItemType::make(Post::class)->label('Blog post')->titleAttribute('title'),
                        ModelItemType::make(PostCategory::class)->label('Blog category')->titleAttribute('name'),
                        ModelItemType::make(TeamMember::class)->label('Team member')->titleAttribute('name'),
                    ]),
            )
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\RememberStaffBrowser::class,
            ]);
    }
}
