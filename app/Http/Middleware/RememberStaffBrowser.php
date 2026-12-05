<?php

namespace App\Http\Middleware;

use App\Support\AdminBar;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Runs on admin screens: marks the browser of an admin or editor, so the website asks for the admin bar there. Visitors
 * never get the cookie, so their pages make no extra request.
 */
class RememberStaffBrowser
{
    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->user()?->seesAdminBar()) {
            if (! $request->cookies->has(AdminBar::COOKIE)) {
                // readable by the website's script, which only looks whether it is there
                Cookie::queue(Cookie::make(AdminBar::COOKIE, '1', 60 * 24 * 30, '/', null, null, false));
            }
        } elseif ($request->cookies->has(AdminBar::COOKIE)) {
            Cookie::queue(Cookie::forget(AdminBar::COOKIE));
        }

        return $next($request);
    }
}
