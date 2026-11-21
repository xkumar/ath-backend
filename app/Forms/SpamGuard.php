<?php

namespace App\Forms;

use App\Models\Form;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Layers against spam, from cheapest to strongest:
 *  1. honeypot field humans never see (bots fill it)
 *  2. signed time token: forms posted faster than a person can type, or without the token, are bots
 *  3. Cloudflare Turnstile (the "I am human" check)
 *  4. content rules: too many links or blocked words
 * Rate limiting (per IP) and duplicate detection are applied by the submitter and the route.
 */
class SpamGuard
{
    public const HONEYPOT = 'website_url';

    public static function issueToken(Form $form): string
    {
        return Crypt::encryptString(json_encode(['f' => $form->slug, 't' => now()->timestamp]));
    }

    /** @return array{ok:bool,reason:?string,expired:bool} */
    public static function checkToken(Form $form, ?string $token): array
    {
        try {
            $d = json_decode(Crypt::decryptString((string) $token), true);
        } catch (DecryptException) {
            return ['ok' => false, 'reason' => 'missing or invalid form token', 'expired' => false];
        }
        if (($d['f'] ?? null) !== $form->slug) {
            return ['ok' => false, 'reason' => 'token belongs to another form', 'expired' => false];
        }
        $age = now()->timestamp - (int) ($d['t'] ?? 0);
        if ($age > 60 * 60 * 6) {
            return ['ok' => false, 'reason' => 'token expired', 'expired' => true];
        }
        if ($age < (int) $form->setting('min_seconds', 4)) {
            return ['ok' => false, 'reason' => "submitted in {$age}s (too fast for a person)", 'expired' => false];
        }

        return ['ok' => true, 'reason' => null, 'expired' => false];
    }

    public static function turnstileEnabled(Form $form): bool
    {
        return (bool) $form->setting('turnstile', true) && filled(config('services.turnstile.secret'));
    }

    public static function verifyTurnstile(?string $response, ?string $ip): bool
    {
        if (blank($response)) {
            return false;
        }
        try {
            $r = Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret'), 'response' => $response, 'remoteip' => $ip,
            ]);

            return (bool) $r->json('success');
        } catch (\Throwable) {
            return false;   // if Cloudflare cannot be reached, do not let the form through unchecked
        }
    }

    /** Content heuristics on the visible text answers. Returns a reason when it looks like spam. */
    public static function contentReason(Form $form, array $textValues): ?string
    {
        $text = mb_strtolower(implode("\n", $textValues));
        $maxLinks = (int) $form->setting('max_links', 2);
        if (preg_match_all('~https?://|www\.~i', $text) > $maxLinks) {
            return 'more than '.$maxLinks.' links in the message';
        }
        foreach (preg_split('/[\r\n,]+/', (string) $form->setting('blocked_words', '')) as $word) {
            $word = trim(mb_strtolower($word));
            if ($word !== '' && str_contains($text, $word)) {
                return 'contains blocked word "'.$word.'"';
            }
        }

        return null;
    }
}
