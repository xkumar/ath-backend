<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AdminBar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/** What the website's admin bar shows for one address. It reads the admin's own login session (the "web" middleware). */
class AdminBarController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('web');

        if (! $user?->seesAdminBar()) {
            Cookie::queue(Cookie::forget(AdminBar::COOKIE));   // logged out or expired: stop asking until the next admin visit

            return response()->json(['data' => null])->header('Cache-Control', 'no-store, private');
        }

        $path = $request->query('path');

        return response()->json(['data' => AdminBar::for(is_string($path) ? $path : '/')])->header('Cache-Control', 'no-store, private');
    }
}
