<?php

use App\Http\Controllers\SocialLoginController;
use Illuminate\Support\Facades\Route;

Route::prefix('endpoints/auth')->controller(SocialLoginController::class)->group(function () {
    Route::get('/session', 'session');
    Route::post('/logout', 'logout');
    Route::post('/{provider}', 'login')->whereIn('provider', ['google', 'apple'])->middleware('throttle:15,1');
});

// Expo Router resolves the screen after loading the same HTML for every app URL.
Route::get('/{path?}', function () {
    return response()->file(public_path('index.html'), ['Cache-Control' => 'no-cache']);
})->where('path', '(?!(?:endpoints|api|up|assets|_expo|storage|public)(?:/|$))[^.]+')
    ->withoutMiddleware('web');
