<?php

namespace App\Support;

use App\Models\Setting;

/** The black footer block of the form emails, filled from Site settings (head office, SOS and the team numbers). */
class EmailFooter
{
    /** @return array{address: ?string, landlines: list<string>, sos: list<string>, team: list<array{name: string, phone: string}>} */
    public static function data(): array
    {
        $s = Setting::pluck('value', 'key');

        return [
            'address' => $s['address'] ?? null,
            'landlines' => collect($s['landlines'] ?? [])->map(fn ($n) => is_array($n) ? ($n['number'] ?? '') : $n)->filter()->values()->all(),
            'sos' => collect([$s['sos_whatsapp'] ?? null, $s['sos_mobile'] ?? null])->filter()->unique()->values()->all(),
            'team' => collect($s['email_team'] ?? [])->filter(fn ($m) => filled($m['name'] ?? null) && filled($m['phone'] ?? null))->map(fn ($m) => ['name' => $m['name'], 'phone' => $m['phone']])->values()->all(),
        ];
    }
}
