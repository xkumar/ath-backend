<?php

namespace App\Support;

use App\Models\Setting;

/**
 * {total-reviews} in any text of the website becomes the total number of reviews on Tripadvisor, Google, Trustpilot and Exped
 * (the four counts in Site settings > Reviews & awards), rounded down to a hundred: 4,827 shows as 4,800.
 */
class ReviewTotal
{
    public const MARKER = '{total-reviews}';

    /** The number as shown ("4,800"), or '' while no review count is entered. */
    public static function text(): string
    {
        $total = (int) collect(['tripadvisor', 'google', 'trustpilot', 'exped'])->sum(fn ($k) => (int) (Setting::where('key', "{$k}_review_count")->value('value') ?? 0));

        return $total >= 100 ? number_format((int) (floor($total / 100) * 100)) : ($total ? (string) $total : '');
    }

    /** The text with the marker replaced. With no counts entered yet, "more than {total-reviews}" is left out instead of leaving a gap. */
    public static function fill(string $text, ?string $number = null): string
    {
        if (! str_contains($text, self::MARKER)) {
            return $text;
        }
        $number ??= self::text();

        return $number !== ''
            ? str_replace(self::MARKER, $number, $text)
            : str_replace(self::MARKER, '', preg_replace('/\s*more than\s*'.preg_quote(self::MARKER, '/').'\s*/i', ' ', $text));
    }
}
