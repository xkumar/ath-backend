<?php

namespace App\Models;

use Awcodes\Curator\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Review extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'date',
            'is_featured' => 'boolean',
        ];
    }

    /** The review sites switched off in the home page's "Loved by travellers" section: they are left out of the home page and the reviews page. */
    public static function hiddenSources(): array
    {
        $d = (array) (HomepageSection::where('type', 'testimonials')->value('data') ?: []);

        return array_values(array_filter(['tripadvisor', 'google', 'trustpilot', 'exped'], fn ($s) => ($d["show_{$s}"] ?? true) === false));
    }

    public function trips(): BelongsToMany
    {
        return $this->belongsToMany(Trip::class, 'review_trip', 'review_id', 'trip_id');
    }

    public function teamMembers(): BelongsToMany
    {
        return $this->belongsToMany(TeamMember::class, 'review_team_member', 'review_id', 'team_member_id');
    }

    public function photoMedia(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'photo_media_id');
    }
}
