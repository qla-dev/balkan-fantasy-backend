<?php

use Illuminate\Support\Facades\Route;

// Expo Router resolves the screen after loading the same HTML for every app URL.
Route::get('/{path?}', function () {
    return response()->file(public_path('index.html'), ['Cache-Control' => 'no-cache']);
})->where('path', '(?!(?:endpoints|api|up|assets|_expo|storage|public)(?:/|$))[^.]+')
    ->withoutMiddleware('web');
