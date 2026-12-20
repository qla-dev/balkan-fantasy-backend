<?php

use App\Http\Controllers\FantasyController;
use App\Http\Controllers\SocialLoginController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if ($request->query('team') === '1') {
        return response()->file(public_path('index.html'), ['Cache-Control' => 'no-cache']);
    }
    $language = $request->query('lang');
    app()->setLocale(in_array($language, ['bs', 'en', 'de'], true) ? $language : 'bs');

    $directory = json_decode(file_get_contents(resource_path('home-players.json')), true, flags: JSON_THROW_ON_ERROR);
    $players = [];
    foreach ($directory['clubs'] as $club) {
        foreach ($club['players'] as $player) {
            $players[$player['id']] = $player + ['club' => $club['name'], 'kit' => $club['kit']];
        }
    }

    return response()->view('home', [
        'copy' => __('home'), 'directory' => $directory, 'playerCount' => count($players),
        'squad' => array_map(fn ($id) => $players[$id], $directory['squad']),
    ])->header('Cache-Control', 'no-cache');
})->withoutMiddleware('web');

Route::get('/{document}', function (Request $request, string $document) {
    $language = $request->query('lang');
    app()->setLocale(in_array($language, ['bs', 'en', 'de'], true) ? $language : 'bs');

    return view('legal', ['document' => $document]);
})->whereIn('document', ['privacy', 'terms', 'cookies'])->withoutMiddleware('web');

Route::post('/endpoints/auth/delete-profile', [FantasyController::class, 'deleteProfile'])
    ->middleware('throttle:6,1,delete-profile')->block(15, 15);

Route::prefix('endpoints/auth')->controller(SocialLoginController::class)->group(function () {
    Route::get('/session', 'session');
    Route::post('/logout', 'logout');
    Route::post('/{provider}', 'login')->whereIn('provider', ['google', 'apple'])->middleware('throttle:15,1');
});

Route::prefix('endpoints/fantasy')->controller(FantasyController::class)->group(function () {
    Route::post('/sync', 'sync')->middleware('throttle:60,1')->block(15, 15);
    Route::get('/overview', 'overview');
    Route::get('/country', 'country');
    Route::get('/managers/{id}', 'profile')->whereNumber('id');
    Route::get('/standings/{scope}', 'standings')->where('scope', 'world|country|BiH|Croatia|Serbia|Slovenia|Montenegro|[0-9]+');
    Route::post('/leagues', 'create')->middleware('throttle:12,1');
    Route::post('/leagues/join', 'join')->middleware('throttle:20,1');
});

// Expo Router resolves the screen after loading the same HTML for every app URL.
Route::get('/{path?}', function () {
    return response()->file(public_path('index.html'), ['Cache-Control' => 'no-cache']);
})->where('path', '(?!(?:endpoints|api|up|assets|_expo|storage|public)(?:/|$))[^.]+')
    ->withoutMiddleware('web');
