<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * The SEO title and description fields. The recommended length is only a guide: a longer text is saved as it is
 * and just shows a warning (search engines may cut it short in their results).
 */
class Seo
{
    public const TITLE = 60;

    public const DESCRIPTION = 160;

    /** "58 / 60", or a warning in the same place when the text is longer than recommended. */
    private static function counter(?string $state, int $recommended): string
    {
        $n = mb_strlen(trim((string) $state));

        return $n > $recommended
            ? "{$n} / {$recommended}: too long, may be cut"
            : "{$n} / {$recommended}";
    }

    public static function title(string $name = 'seo.title'): TextInput
    {
        return TextInput::make($name)->label('SEO title')
            ->live(debounce: 400)
            ->hint(fn (?string $state): string => self::counter($state, self::TITLE))
            ->hintColor(fn (?string $state): string => mb_strlen(trim((string) $state)) > self::TITLE ? 'warning' : 'gray');
    }

    public static function description(string $name = 'seo.description', int $rows = 2): Textarea
    {
        return Textarea::make($name)->label('SEO description')->rows($rows)
            ->live(debounce: 400)
            ->hint(fn (?string $state): string => self::counter($state, self::DESCRIPTION))
            ->hintColor(fn (?string $state): string => mb_strlen(trim((string) $state)) > self::DESCRIPTION ? 'warning' : 'gray');
    }
}
