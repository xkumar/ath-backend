<?php

namespace App\Models;

use Datlechin\FilamentMenuBuilder\Concerns\HasMenuItems;
use Datlechin\FilamentMenuBuilder\Contracts\MenuLinkable;
use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeamMember extends Model implements MenuLinkable
{
    use HasMenuItems;

    use SoftDeletes;

    /** The team categories (a member can be in several). */
    public const CATEGORIES = [
        'founder' => 'Founder',
        'administration' => 'Administration',
        'representatives' => 'Representatives',
        'trekking-guide' => 'Trekking guide',
        'tour-guide' => 'Tour guide',
        'climbing-guide' => 'Climbing guide',
        'mountain-biking-guide' => 'Mountain biking guide',
        'camping-cook' => 'Camping cook',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'seo' => 'array',
            'categories' => 'array',
            'chips' => 'array',
            'contact' => 'array',
            'led_trip_ids' => 'array',
            'galleries' => 'array',
            'has_video' => 'boolean',
            'certificates' => 'array',
            'is_active' => 'boolean',
            'import_report' => 'array',
        ];
    }

    public function getMenuTitle(): string
    {
        return (string) $this->name;
    }

    /** Path on the public site (the frontend owns the host). */
    public function getMenuUrl(): string
    {
        return '/team/'.$this->slug.'/';
    }

    public function reviews(): BelongsToMany
    {
        return $this->belongsToMany(Review::class, 'review_team_member', 'team_member_id', 'review_id');
    }

    public function videoReviews(): BelongsToMany
    {
        return $this->belongsToMany(VideoReview::class, 'video_review_team_member', 'team_member_id', 'video_review_id');
    }

    public function photoMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'photo_media_id');
    }
}
