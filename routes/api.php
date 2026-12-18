<?php

use App\Football\FixtureDirectory;
use App\Football\PlayerDirectory;
use App\Http\Controllers\OtaController;
use App\Http\Controllers\SocialLoginController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['app' => 'Balkan Fantasy', 'version' => '1.0.0']);

Route::get('/ota/manifest', [OtaController::class, 'manifest']);
Route::get('/ota/assets/{filename}', [OtaController::class, 'asset'])
    ->where('filename', '[A-Za-z0-9_-]{43}\.[a-z0-9]{2,5}');

Route::match(['get', 'post'], '/auth/apple/callback', [SocialLoginController::class, 'appleCallback']);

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
