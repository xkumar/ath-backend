<?php

namespace App\Models;

use App\Support\IconRegistry;
use Illuminate\Database\Eloquent\Model;

/** One icon of the site. Edited in Website > Icons; the pages read all icons from /api/icons. */
class Icon extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_builtin' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => IconRegistry::forget());
        static::deleted(fn () => IconRegistry::forget());
    }

    public function getKeyNameForPage(): string
    {
        return $this->set.'-'.$this->name;
    }

    /** The drawing as a full <svg> (for the admin previews). */
    public function svg(string $attrs = ''): string
    {
        return '<svg viewBox="'.e($this->view_box).'" '.$attrs.'>'.$this->body.'</svg>';
    }
}
