<?php

namespace App\Models;

use App\Payments\EmailDefaults;
use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** The template for a key. It is created from the defaults the first time it is needed, so a fresh install just works. */
    public static function forKey(string $key): self
    {
        return self::firstOrCreate(['key' => $key], EmailDefaults::get($key));
    }

    public function resetToDefault(): void
    {
        $d = EmailDefaults::get($this->key);
        $this->update(['subject' => $d['subject'], 'body' => $d['body'], 'to' => $d['to'], 'reply_to' => $d['reply_to']]);
    }
}
