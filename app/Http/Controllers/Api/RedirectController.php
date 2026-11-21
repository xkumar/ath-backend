<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NotFoundLog;
use App\Models\Redirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The redirect rules for the website's proxy, the hits it counted, and the "page not found" log. */
class RedirectController extends Controller
{
    /** Every active rule, short keys: the proxy keeps the list in memory for a moment. */
    public function index(): JsonResponse
    {
        return response()->json(['data' => Redirect::where('is_active', true)->orderBy('id')->get(['from_path', 'to_path', 'status_code'])
            ->map(fn ($r) => ['from' => $r->from_path, 'to' => $r->to_path, 'status' => $r->status_code])->values()])
            ->header('Cache-Control', 'public, max-age=20');
    }

    /** The proxy reports how many times each rule was used since its last report. Only the website itself may do this (shared secret). */
    public function hits(Request $request): JsonResponse
    {
        $secret = (string) config('services.frontend.revalidate_secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('x-revalidate-secret')), 403);
        foreach ((array) $request->input('hits', []) as $from => $n) {
            Redirect::where('from_path', Redirect::normalize((string) $from, true))->increment('hits', max(0, min((int) $n, 100000)));
        }

        return response()->json(['ok' => true]);
    }

    /** A visitor's browser tells us the address it asked for was not found. */
    public function notFound(Request $request): JsonResponse
    {
        $d = $request->validate(['path' => ['required', 'string', 'max:300'], 'referrer' => ['nullable', 'string', 'max:300']]);
        $path = Redirect::normalize($d['path'], true);
        // our own technical addresses, files that bots look for and rules that already exist are not worth a line
        if (preg_match('#^/(api|_next|storage|admin|wp-|\.well-known)#', $path) || preg_match('#\.(php|asp|aspx|env|git|sql|zip)(/|$)#i', $path)
            || Redirect::where('from_path', $path)->exists()) {
            return response()->json(['ok' => true]);
        }
        $log = NotFoundLog::firstOrNew(['path' => $path]);
        if (! $log->exists && NotFoundLog::count() >= 5000) {
            return response()->json(['ok' => true]);   // the list cannot be filled up without end
        }
        $log->hits = $log->exists ? $log->hits + 1 : 1;
        $log->referrer = ! empty($d['referrer']) ? $d['referrer'] : $log->referrer;
        $log->last_seen_at = now();
        $log->save();

        return response()->json(['ok' => true]);
    }
}
