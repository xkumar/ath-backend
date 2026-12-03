<?php

namespace App\Filament\Resources\Pages\Pages;

/**
 * The Team template writes its short text with a text editor; other templates write the same saved value (sections.intro) in a plain
 * box. A hidden editor still rewrites a value into its own format, so those pages would not save. The editor therefore works on its
 * own form field (sections.team_intro), copied from and back to sections.intro here.
 */
trait KeepsTeamIntro
{
    private function toTeamField(array $data): array
    {
        $data['sections']['team_intro'] = $data['sections']['intro'] ?? null;

        return $data;
    }

    private function fromTeamField(array $data): array
    {
        if (! isset($data['sections'])) {
            return $data;
        }
        if (($data['template'] ?? null) === 'team') {
            $text = $data['sections']['team_intro'] ?? null;
            // an editor left empty gives "<p></p>": nothing was written, so the page keeps showing its default text
            $data['sections']['intro'] = trim(html_entity_decode(strip_tags((string) $text)), " \t\n\r\u{A0}") === '' ? null : $text;
        }
        unset($data['sections']['team_intro']);

        return $data;
    }
}
