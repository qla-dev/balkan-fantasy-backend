<?php

use App\Football\FixtureDirectory;
use App\Football\PlayerDirectory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['app' => 'Balkan Fantasy', 'version' => '1.0.0']);

// The Apple response stays in the URL fragment. The opener owns the Laravel session.
Route::get('/auth/apple/callback', function () {
    $nonce = base64_encode(random_bytes(18));

    return response()->view('apple-callback', ['nonce' => $nonce])->withHeaders([
        'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'",
        'Cache-Control' => 'no-store',
        'Referrer-Policy' => 'no-referrer',
    ]);
});

// Serve the last local directory if the browser cannot reach the live relay.
Route::get('/api/football', function () {
    $snapshot = Cache::store('file')->remember('football:web-snapshot', 60, function () {
        $fixtures = FixtureDirectory::load();
        $players = new PlayerDirectory(PlayerDirectory::recentFixtures($fixtures));

        return ['fixtures' => array_values($fixtures), 'clubs' => $players->clubs($fixtures)];
    });

    return response()->json($snapshot)->header('Cache-Control', 'public, max-age=30');
});

// A successful upgrade never reaches Laravel. Report only which step was missed.
Route::get('/ws', function () {
    $upgrade = strcasecmp((string) request()->header('Upgrade'), 'websocket') === 0;

    return response()->json([
        'message' => 'WebSocket upgrade required.',
        'reason' => $upgrade ? 'upgrade_not_proxied' : 'upgrade_header_missing',
    ], 426, ['Upgrade' => 'websocket', 'Cache-Control' => 'no-store']);
});
