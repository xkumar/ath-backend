<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/mock-pay/{reference}', [\App\Http\Controllers\MockPayController::class, 'show']);
Route::post('/mock-pay/{reference}', [\App\Http\Controllers\MockPayController::class, 'decide']);
