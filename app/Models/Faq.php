<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Faq extends Model
{
    use \App\Models\Concerns\RefreshesFrontend;

    protected $guarded = [];

    public function group(): BelongsTo
    {
        return $this->belongsTo(FaqGroup::class, 'faq_group_id');
    }
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
