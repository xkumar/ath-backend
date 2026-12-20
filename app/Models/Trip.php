<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Trip extends Model implements MenuLinkable
{
    use \App\Models\Concerns\RedirectsOnSlugChange;
    use \App\Models\Concerns\RefreshesFrontend;

    use HasMenuItems;

    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'show_pdf' => 'boolean',
            'why_points' => 'array',
            'packing_notes' => 'array',
            'elevation_profile' => 'array',
            'facts' => 'array',
            'best_months' => 'array',
            'trust_signals' => 'array',
            'seo' => 'array',
            'import_report' => 'array',
            'allow_private' => 'boolean',
            'private_show_dates' => 'boolean',
            'private_group_pricing' => 'boolean',
            'private_price_tiers' => 'array',
            'show_distance' => 'boolean',
            'distance_table' => 'array',
            'is_travelers_choice' => 'boolean',
            'show_tripadvisor' => 'boolean',
            'inclusion_groups' => 'array',
            'itinerary_notes' => 'array',
            'custom_notes' => 'array',
            'group_departures' => 'boolean',
            'group_pricing' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** The fewest travelers a departure of this trip can be booked for (1 unless the admin sets more). */
    public function minParticipants(?Departure $departure = null): int
    {
        return max(1, (int) ($departure?->kind === 'private' ? $this->private_min_pax : $this->min_participants));
    }

    /** How many days before its start a departure of this kind stops being bookable. */
    public function bookingDeadlineDays(string $kind = 'group'): int
    {
        return max(0, (int) ($kind === 'private' ? $this->private_booking_deadline_days : $this->booking_deadline_days));
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Destination::class);
    }
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
    /** The other activities whose pages also list this trip (the main one is `activity`). */
    public function moreActivities(): BelongsToMany
    {
        return $this->belongsToMany(Activity::class, 'activity_trip', 'trip_id', 'activity_id');
    }
    /** The trips of an activity: the ones with it as main activity and the ones that also show in it. */
    public function scopeInActivity($q, int $activityId)
    {
        return $q->where(fn ($w) => $w->where('trips.activity_id', $activityId)->orWhereHas('moreActivities', fn ($a) => $a->where('activities.id', $activityId)));
    }
    /** Main activity first, then the others: the ids of every activity page this trip is on. @return array<int, int> */
    public function activityIds(): array
    {
        return collect([$this->activity_id])->merge($this->moreActivities->pluck('id'))->filter()->unique()->values()->all();
    }
    public function departures(): HasMany
    {
        return $this->hasMany(Departure::class)->orderBy('start_date');
    }
    public function seasonOffer(): BelongsTo
    {
        return $this->belongsTo(SeasonOffer::class);
    }

    /** The offer chosen for this trip, only while it is switched on and within its dates. */
    public function liveOffer(): ?SeasonOffer
    {
        $o = $this->seasonOffer;

        return $o && $o->is_active && $o->starts_at <= now() && $o->ends_at >= now() ? $o : null;
    }

    /** The promo codes of the live offer that apply to this trip (made for it, or for every trip on the offer). */
    public function offerCodes(): \Illuminate\Support\Collection
    {
        $o = $this->liveOffer();

        return $o ? $o->promoCodes()->where('is_active', true)->get()
            ->filter(fn ($c) => ! $c->scope || in_array((int) $this->id, array_map('intval', $c->scope), true))->values() : collect();
    }

    /** The code that gives the lowest per-person price (whole dollars) for this trip's offer, or null when the trip has none. */
    public function offerCode(int $dollars): ?PromoCode
    {
        return $this->offerCodes()->sortBy(fn ($c) => $c->priceFor($dollars))->first();
    }

    /** A per-person price after the offer's best code. The offer prices come from the promo codes assigned to the trip. */
    public function offerPrice(int $dollars): int
    {
        return ($c = $this->offerCode($dollars)) ? $c->priceFor($dollars) : $dollars;
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(PriceTier::class)->orderBy('min_pax');
    }
    public function itineraryDays(): HasMany
    {
        return $this->hasMany(ItineraryDay::class)->orderBy('day_no');
    }
    public function notices(): HasMany
    {
        return $this->hasMany(TripNotice::class)->orderBy('sort');
    }
    public function packingItems(): HasMany
    {
        return $this->hasMany(PackingItem::class)->orderBy('sort');
    }
    public function faqs(): HasMany
    {
        return $this->hasMany(Faq::class)->orderBy('sort');
    }
    public function media(): HasMany
    {
        return $this->hasMany(TripMedia::class)->orderBy('sort');
    }
    public function regions(): BelongsToMany
    {
        return $this->belongsToMany(Region::class, 'region_trip', 'trip_id', 'region_id');
    }
    public function relatedTrips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'related_trips', 'trip_id', 'related_trip_id')->withPivot('sort');
    }
    /** The shared add-ons ticked on this trip. */
    public function addons(): BelongsToMany
    {
        return $this->belongsToMany(Addon::class, 'addon_trip', 'trip_id', 'addon_id');
    }
    /** The add-ons written on this trip only. */
    public function customAddons(): HasMany
    {
        return $this->hasMany(Addon::class)->orderBy('sort')->orderBy('id');
    }
    /** Every add-on a traveler can pick for this trip, in the order of the booking form: the custom ones first, then the shared ones. */
    public function offeredAddons(): \Illuminate\Support\Collection
    {
        $own = $this->customAddons()->where('is_active', true)->get();
        $shared = $this->addons()->where('addons.is_active', true)->orderBy('addons.sort')->orderBy('addons.id')->get();

        return $own->concat($shared)->values();
    }
    public function videoReviews(): BelongsToMany
    {
        return $this->belongsToMany(VideoReview::class, 'video_review_trip', 'trip_id', 'video_review_id')->orderBy('video_reviews.sort')->orderBy('video_reviews.id');
    }
    public function reviews(): BelongsToMany
    {
        return $this->belongsToMany(Review::class, 'review_trip', 'trip_id', 'review_id');
    }

    /**
     * The private trip's own prices (Departures > Private trip), or null when it is booked at the trip's normal price.
     *
     * @return array{group: bool, tiers: list<array{min_pax: int, max_pax: ?int, label: ?string, price_cents: int, is_display: bool}>}|null
     */
    public function privatePricing(): ?array
    {
        if (! $this->private_group_pricing) {
            return $this->private_price_cents ? ['group' => false, 'tiers' => [['min_pax' => 1, 'max_pax' => null, 'label' => null, 'price_cents' => (int) $this->private_price_cents, 'is_display' => true]]] : null;
        }
        $tiers = collect($this->private_price_tiers ?? [])->filter(fn ($t) => filled($t['price_cents'] ?? null))->map(fn ($t) => [
            'min_pax' => (int) ($t['min_pax'] ?? 1), 'max_pax' => filled($t['max_pax'] ?? null) ? (int) $t['max_pax'] : null, 'label' => ($t['label'] ?? null) ?: null,
            'price_cents' => (int) $t['price_cents'], 'is_display' => (bool) ($t['is_display'] ?? false),
        ])->sortBy('min_pax')->values()->all();

        return $tiers ? ['group' => true, 'tiers' => $tiers] : null;
    }

    /** Booking provider is set per trip (wetravel or hbl). A private trip date is always booked with our own (HBL) form. */
    public function providerFor(?Departure $departure = null): ?string
    {
        return $departure?->kind === 'private' ? 'hbl' : $this->booking_provider;
    }

    /** Deposit percent: trip override, else the destination's. */
    /** The price for one person when group size does not matter, in cents (null while it is not set). */
    public function singlePriceCents(): ?int
    {
        return $this->price_cents ?: null;
    }

    public function depositPercent(): float
    {
        return (float) $this->destination->deposit_percent;   // one place: the destination (Destinations > Deposit)
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published');
    }

    public function getMenuTitle(): string
    {
        return (string) $this->title;
    }

    /** Path on the public site (the frontend owns the host). */
    public function getMenuUrl(): string
    {
        return '/trip/'.$this->slug.'/';
    }

    public function cardImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'card_image_id');
    }

    public function mapImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'map_image_id');
    }

    public function mapFile(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'map_file_id');
    }

    public function galleryMedia(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'trip_media', 'trip_id', 'media_id')->withPivot('sort', 'role')->orderByPivot('sort');
    }
}
