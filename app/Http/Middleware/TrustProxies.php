<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;

/**
 * Visitors reach this API through the website (and a CDN or proxy in front of it), so their own address is in the
 * X-Forwarded-For header. It is believed only from the addresses in TRUSTED_PROXIES. Without this every visitor shares one
 * address: the rate limits (forms, checkout, PDF downloads) and the IP on form entries would be the website's, not theirs.
 *
 * The list is read when the request is handled: in bootstrap/app.php it would be read before .env is loaded, and be ignored.
 */
class TrustProxies extends Middleware
{
    protected function proxies()
    {
        $list = trim((string) config('app.trusted_proxies'));

        // "*" only means "everyone" as a plain string, not as an entry of a list
        return in_array($list, ['*', '**'], true) ? $list : array_values(array_filter(array_map('trim', explode(',', $list))));
    }
}
