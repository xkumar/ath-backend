<?php

namespace App\Support;

/**
 * The address of the public website, used for the "View" / "live link" buttons of the admin and for the links in emails and PDFs.
 * It is the FRONTEND_URL of the .env file. On a live server (APP_ENV=production) a missing value, or one that still says localhost,
 * is replaced by the main domain of APP_URL (the admin lives under /backend on that domain), so a forgotten setting never sends
 * visitors or the team to "localhost".
 */
class FrontendUrl
{
    public static function resolve(?string $frontend, ?string $appUrl, ?string $environment): string
    {
        $frontend = rtrim(trim((string) $frontend), '/');
        $isLocal = fn (string $url): bool => in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), ['', 'localhost', '127.0.0.1', '::1', '[::1]'], true);

        if ($frontend !== '' && ! ($environment === 'production' && $isLocal($frontend))) {
            return $frontend;
        }

        $appUrl = trim((string) $appUrl);
        if ($environment === 'production' && $appUrl !== '' && ! $isLocal($appUrl)) {
            $p = parse_url($appUrl);

            return ($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');   // the main domain, without the /backend path
        }

        return $frontend !== '' ? $frontend : 'http://localhost:3000';
    }
}
