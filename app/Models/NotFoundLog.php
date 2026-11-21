<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address visitors asked for and did not find (Website > Broken links): turn it into a redirect with one click. */
class NotFoundLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
