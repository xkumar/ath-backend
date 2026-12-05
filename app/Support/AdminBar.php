<?php

namespace App\Support;

use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Destinations\DestinationResource;
use App\Filament\Resources\HomepageSections\HomepageSectionResource;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\PostCategories\PostCategoryResource;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Regions\RegionResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\SeasonOffers\SeasonOfferResource;
use App\Filament\Resources\TeamMembers\TeamMemberResource;
use App\Filament\Resources\Trips\TripResource;
use App\Filament\Resources\VideoReviews\VideoReviewResource;
use App\Models\Activity;
use App\Models\Destination;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Region;
use App\Models\TeamMember;
use App\Models\Trip;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The bar staff see on the website while they are logged in to the admin: for the address being looked at, the link that
 * edits it. Admins and editors get it (User::seesAdminBar()).
 */
class AdminBar
{
    /** The browser cookie that tells the website to ask for the bar. It grants nothing: the admin login does. */
    public const COOKIE = 'ath_staff';

    /** A page template whose list is kept somewhere else in the admin: [button text, resource]. */
    private const TEMPLATE_LISTS = [
        'blog' => ['Blog posts', PostResource::class],
        'team' => ['Team members', TeamMemberResource::class],
        'reviews' => ['Reviews', ReviewResource::class],
        'video-reviews' => ['Video reviews', VideoReviewResource::class],
        'offers' => ['Season offers', SeasonOfferResource::class],
        'find-trips' => ['Trips', TripResource::class],
    ];

    /** @return array{edit: ?array, more: list<array>, create: list<array>, dashboard: string} */
    public static function for(string $path): array
    {
        $parts = array_values(array_filter(explode('/', strtolower((string) parse_url($path, PHP_URL_PATH))), 'strlen'));
        [$edit, $more] = self::target($parts);

        return [
            'edit' => $edit,
            'more' => $more,
            'create' => [
                self::link('Trip', TripResource::getUrl('create', panel: 'admin')),
                self::link('Blog post', PostResource::getUrl('create', panel: 'admin')),
                self::link('Page', PageResource::getUrl('create', panel: 'admin')),
                self::link('Team member', TeamMemberResource::getUrl('create', panel: 'admin')),
            ],
            'dashboard' => self::address(route('filament.admin.pages.dashboard')),
        ];
    }

    /** @return array{0: ?array, 1: list<array>} the edit button of this address, and any further buttons */
    private static function target(array $parts): array
    {
        if ($parts === []) {
            return [self::link('Edit home page', HomepageSectionResource::getUrl('index', panel: 'admin')), []];
        }

        [$first, $second] = [$parts[0], $parts[1] ?? null];

        if ($second !== null) {
            return [match ($first) {
                'trip' => self::record('Edit trip', TripResource::class, Trip::where('slug', $second)->first()),
                'team' => self::record('Edit team member', TeamMemberResource::class, TeamMember::where('slug', $second)->first()),
                'category' => self::modal('Edit category', PostCategoryResource::class, PostCategory::where('slug', $second)->first()),
                default => null,
            }, []];
        }

        // Pages, posts, destinations, activities and regions share the root address. The website shows the first published
        // one in this order, so that comes first here too; a draft is offered only when nothing published has the address.
        $found = [];
        foreach ([Page::class, Post::class, Destination::class, Activity::class, Region::class] as $model) {
            if ($record = $model::where('slug', $first)->first()) {
                $found[] = $record;
            }
        }
        $record = collect($found)->first(fn (Model $m) => ! self::isHidden($m)) ?? ($found[0] ?? null);

        $edit = match (true) {
            $record instanceof Page => self::record('Edit page', PageResource::class, $record),
            $record instanceof Post => self::record('Edit blog post', PostResource::class, $record),
            $record instanceof Destination => self::record('Edit destination', DestinationResource::class, $record),
            $record instanceof Activity => self::record('Edit activity', ActivityResource::class, $record),
            $record instanceof Region => self::modal('Edit region', RegionResource::class, $record),
            default => null,
        };

        $more = [];
        if ($record instanceof Page && ($list = self::TEMPLATE_LISTS[$record->template] ?? null)) {
            $more[] = self::link($list[0], $list[1]::getUrl('index', panel: 'admin'));
        }

        return [$edit, $more];
    }

    /** True when visitors cannot see the record (the bar then marks it "Hidden"). */
    private static function isHidden(Model $m): bool
    {
        return match (true) {
            $m instanceof Trip => $m->status !== 'published',
            $m instanceof Page, $m instanceof Post => $m->status !== 'published' || ($m->published_at && $m->published_at > now()),
            $m instanceof Destination, $m instanceof Activity, $m instanceof TeamMember => ! $m->is_active,
            default => false,
        };
    }

    private static function record(string $label, string $resource, ?Model $record): ?array
    {
        return $record ? self::link($label, $resource::getUrl('edit', ['record' => $record], panel: 'admin'), self::isHidden($record)) : null;
    }

    /** Categories and regions are edited in a pop-up over their list: the address opens it. */
    private static function modal(string $label, string $resource, ?Model $record): ?array
    {
        if (! $record) {
            return null;
        }

        return self::link($label, $resource::getUrl('index', panel: 'admin').'?'.http_build_query(['tableAction' => 'edit', 'tableActionRecord' => $record->getKey()]));
    }

    private static function link(string $label, string $url, bool $hidden = false): array
    {
        return ['label' => $label, 'url' => self::address($url), 'hidden' => $hidden];
    }

    /**
     * The admin address as set in APP_URL. The request reaches the backend through the website, so its own host would
     * be the website's and would miss the folder the admin lives in (/backend on the live server).
     */
    private static function address(string $url): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim(Str::after($url, rtrim(url('/'), '/')), '/');
    }
}
