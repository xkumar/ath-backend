<?php

namespace App\Http\Middleware;

use App\Support\ReviewTotal;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every text the website API sends: {total-reviews} becomes the total number of reviews (see ReviewTotal). */
class FillReviewTotal
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $json = $response->getContent();
            if (is_string($json) && str_contains($json, ReviewTotal::MARKER)) {
                $response->setContent(ReviewTotal::fill($json));
            }
        }

        return $response;
    }
}
