<?php

namespace App\Support;

use Filament\Forms\Components\RichEditor\RichContentRenderer;

/** A one-line text written in the rich text editor (a heading or a question): bold, italic and links, without the paragraph around it. */
class InlineText
{
    /** For showing inside a heading: inline tags only. Text saved before the editor (plain) is escaped. */
    public static function html(?string $value): string
    {
        $value = trim((string) $value);
        if (! str_contains($value, '<')) {
            return e($value, false);
        }

        return trim(strip_tags(preg_replace('#</p>\s*<p[^>]*>|<br\s*/?>#i', ' ', $value), '<strong><b><em><i><u><s><a><sup><sub>'));
    }

    /** Longer text as paragraphs: rich text is returned as it is, plain text is escaped (a blank line starts a new paragraph). */
    public static function paragraphs(?string $value): string
    {
        $value = trim((string) $value);
        if (str_starts_with($value, '<')) {
            return $value;
        }

        return collect(preg_split('/\R{2,}/', $value))->map('trim')->filter()->map(fn ($p) => '<p>'.nl2br(e($p, false), false).'</p>')->implode('');
    }

    /** The words only, for search engines and lists. */
    public static function plain(?string $value): string
    {
        return trim(html_entity_decode(strip_tags(self::html($value)), ENT_QUOTES | ENT_HTML5), " \t\n\r\0\x0B\u{00A0}");
    }

    /** The name of a repeater row in the admin. While it is being edited the editor holds a document (an array), not text. */
    public static function label(mixed $value): ?string
    {
        $text = is_array($value) ? trim(RichContentRenderer::make($value)->toText()) : self::plain($value);

        return $text === '' ? null : $text;
    }
}
