<?php

use App\Http\Controllers\Api\FormController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\TripController;
use Illuminate\Support\Facades\Route;

// The website's "edit this page" bar: needs the admin's login session, so it runs with the web middleware.
Route::get('/admin-bar', \App\Http\Controllers\Api\AdminBarController::class)->middleware(['web', 'throttle:120,1']);

Route::get('/home', [\App\Http\Controllers\Api\HomeController::class, 'show']);
Route::get('/icons', fn () => response()->json(['data' => collect(\App\Support\IconRegistry::all())->reject(fn ($i) => in_array($i['set'], \App\Support\IconRegistry::IMAGE_SETS, true) || \App\Support\IconRegistry::isPicture($i))->map(fn ($i) => ['viewBox' => $i['viewBox'], 'label' => $i['label'], 'body' => $i['body']])]));
Route::get('/icons/{name}.svg', function (string $name) {
    $i = \App\Support\IconRegistry::all()[$name] ?? abort(404);

    return response('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="'.e($i['viewBox']).'">'.$i['body'].'</svg>', 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=300']);
})->where('name', '[a-z0-9-]+');
Route::get('/sitemap', [\App\Http\Controllers\Api\SitemapController::class, 'index']);
Route::get('/site-map', [\App\Http\Controllers\Api\SitemapController::class, 'page']);
Route::get('/sitemap/types', [\App\Http\Controllers\Api\SitemapController::class, 'types']);
Route::get('/sitemap/{type}', [\App\Http\Controllers\Api\SitemapController::class, 'show']);
Route::get('/posts', [\App\Http\Controllers\Api\PostController::class, 'index']);
Route::get('/posts/{slug}', [\App\Http\Controllers\Api\PostController::class, 'show']);
Route::get('/categories', [\App\Http\Controllers\Api\CategoryController::class, 'index']);
Route::get('/categories/{slug}', [\App\Http\Controllers\Api\CategoryController::class, 'show']);
Route::get('/team', [\App\Http\Controllers\Api\TeamController::class, 'index']);
Route::get('/team/{slug}', [\App\Http\Controllers\Api\TeamController::class, 'show']);
Route::get('/pages', [\App\Http\Controllers\Api\PageController::class, 'index']);
Route::get('/pages/{slug}', [\App\Http\Controllers\Api\PageController::class, 'show']);
Route::get('/destinations', [\App\Http\Controllers\Api\DestinationController::class, 'index']);
Route::get('/destinations/{slug}', [\App\Http\Controllers\Api\DestinationController::class, 'show']);
Route::get('/activities', [\App\Http\Controllers\Api\ActivityController::class, 'index']);
Route::get('/activities/{slug}', [\App\Http\Controllers\Api\ActivityController::class, 'show']);
Route::get('/redirects', [\App\Http\Controllers\Api\RedirectController::class, 'index']);
Route::post('/redirects/hits', [\App\Http\Controllers\Api\RedirectController::class, 'hits']);
Route::post('/not-found', [\App\Http\Controllers\Api\RedirectController::class, 'notFound'])->middleware('throttle:not-found');
Route::get('/regions', [\App\Http\Controllers\Api\RegionController::class, 'index']);
Route::get('/regions/{slug}', [\App\Http\Controllers\Api\RegionController::class, 'show']);
Route::get('/site', [\App\Http\Controllers\Api\SiteController::class, 'show']);
Route::get('/trips', [TripController::class, 'index']);
Route::get('/trips/{slug}/pdf', [TripController::class, 'pdf'])->middleware('throttle:trip-pdf');
Route::get('/trips/{slug}/distance', [TripController::class, 'distancePdf'])->middleware('throttle:trip-pdf');   // for the team: map, elevation and distance as a PDF
Route::get('/trips/{slug}/packing', [TripController::class, 'packingPdf'])->middleware('throttle:trip-pdf');   // the packing list as a PDF, like /pdf and /distance
Route::get('/trips/{slug}/packing-list', [TripController::class, 'packingPdf'])->middleware('throttle:trip-pdf');   // (the same, with the longer name)
Route::get('/trips/{slug}/map-download', [\App\Http\Controllers\Api\TripController::class, 'downloadMap']);
Route::get('/trips/{slug}', [TripController::class, 'show']);
Route::get('/menus', [MenuController::class, 'index']);

Route::get('/forms/{slug}', [FormController::class, 'show']);
Route::get('/forms/{slug}/session', [FormController::class, 'session'])->middleware('throttle:30,1');
Route::post('/forms/{slug}/submit', [FormController::class, 'submit'])->middleware('throttle:form-submit');

// Own checkout (HBL trips): price quote, create the booking, bank callback, result for the thank-you page.
Route::post('/bookings/quote', [\App\Http\Controllers\Api\BookingController::class, 'quote'])->middleware('throttle:60,1');
Route::post('/bookings', [\App\Http\Controllers\Api\BookingController::class, 'store'])->middleware('throttle:checkout');
Route::get('/payments/{reference}', [\App\Http\Controllers\Api\BookingController::class, 'status'])->middleware('throttle:60,1');
// The public /pay/ page (a payment of any amount, for a trip or something else).
Route::get('/pay', [\App\Http\Controllers\Api\PayController::class, 'show']);
Route::post('/pay', [\App\Http\Controllers\Api\PayController::class, 'store'])->middleware('throttle:checkout');
Route::post('/payments/callback', \App\Http\Controllers\Api\PaymentCallbackController::class);
