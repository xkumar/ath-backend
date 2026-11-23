<?php

namespace App\Support\TripImport;

use App\Support\ItineraryNotes;

/**
 * The old itinerary pages carry the same notice on many days and trips ("Helicopter Option", "Pokhara Road Update"). On this site such a note is
 * written once in Site settings > Notes and placed in a day with its marker, {{note:helicopter-option}}. When a trip is imported, a notice whose
 * title is the title of a site note is replaced by that note's marker, so it stays one text that is changed in one place.
 */
final class NoteMarkers
{
    /** @var array<string, string>|null normalised title => note id */
    private static ?array $titles = null;

    /** Forgets the site notes read so far (tests change them). */
    public static function reset(): void
    {
        self::$titles = null;
    }

    private static function key(string $title): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
    }

    /** @return array<string, string> */
    private static function titles(): array
    {
        return self::$titles ??= collect(ItineraryNotes::all())
            ->filter(fn ($n) => filled($n['title'] ?? null) && filled($n['text'] ?? null))
            ->mapWithKeys(fn ($n) => [self::key($n['title']) => $n['id']])->all();
    }

    /** The text of a day with each notice that is a site note replaced by its marker. @return array{0: string, 1: list<string>} the text and the ids of the notes placed */
    public static function apply(?string $html): array
    {
        $html = (string) $html;
        $placed = [];
        $titles = self::titles();
        if ($html === '' || ! $titles || ! str_contains($html, '<blockquote')) {
            return [$html, $placed];
        }

        // a notice is read as <blockquote><p><strong>Title</strong></p> text...</blockquote> (see HtmlCleaner)
        $out = preg_replace_callback('~<blockquote>\s*<p>\s*<strong>(.*?)</strong>\s*</p>.*?</blockquote>~is', function ($m) use ($titles, &$placed) {
            $id = $titles[self::key($m[1])] ?? null;
            if (! $id) {
                return $m[0];
            }
            $placed[] = $id;

            return '<p>'.ItineraryNotes::marker($id).'</p>';
        }, $html);

        return [$out ?? $html, $placed];
    }
}
