<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

final class DeviceLogin
{
    public const COOKIE = 'bf_device';

    private const PATH = '/endpoints/auth';
    private const DAYS = 365;

    private static function devices(): Builder
    {
        return DB::connection(config('database.fantasy'))->table('fantasy_device_logins');
    }

    private static function native(Request $request): bool
    {
        return in_array($request->header('X-Balkan-Client'), ['ios', 'android'], true)
            && ! $request->hasHeader('Origin') && ! $request->hasHeader('Sec-Fetch-Site');
    }

    // The normal session must also stop working when its device is revoked.
    public static function active(Request $request): bool
    {
        $hash = $request->session()->get('device_login');

        return ! $hash || self::devices()->where('token_hash', $hash)
            ->where('account', $request->session()->get('manager.id'))
            ->where('expires_at', '>', now()->timestamp)->exists();
    }

    public static function remember(Request $request): void
    {
        if (! self::native($request)) {
            return;
        }

        $session = $request->session();
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        self::devices()->where('expires_at', '<=', now()->timestamp)->delete();
        self::devices()->insert([
            'token_hash' => $hash,
            'account' => $session->get('manager.id'),
            'provider' => $session->get('manager.provider'),
            'expires_at' => now()->addDays(self::DAYS)->timestamp,
        ]);
        $session->put('device_login', $hash);
        self::persist($request, $token);
    }

    // Only the session lookup may restore an account. Logout cannot sign it back in.
    public static function resume(Request $request): void
    {
        $session = $request->session();
        $native = self::native($request);
        $bound = $session->get('device_login');
        if (! $native && ! $bound) {
            return;
        }

        if ($session->has('manager.id') && ! $bound) {
            // Upgrade an existing, still-authenticated installation after the OTA.
            if ($session->has('manager.profileId') && ! DB::connection(config('database.fantasy'))
                ->table('fantasy_managers')->where('id', $session->get('manager.profileId'))
                ->where('account', $session->get('manager.id'))->exists()) {
                $session->invalidate();
                $session->regenerateToken();
                self::forgetCookie();
                return;
            }
            self::remember($request);
            return;
        }

        $token = $native ? $request->cookie(self::COOKIE) : null;
        $presented = is_string($token) && strlen($token) === 64 ? hash('sha256', $token) : null;
        $hash = $bound ?? $presented;
        if (! $hash) {
            return;
        }
        $device = self::devices()->where('token_hash', $hash)->where('expires_at', '>', now()->timestamp)->first();
        if (! $device || ($bound && $device->account !== $session->get('manager.id'))) {
            $session->invalidate();
            $session->regenerateToken();
            self::forgetCookie();
            return;
        }

        if (! $bound) {
            $session->regenerate(true);
            $session->put('manager', ['id' => $device->account, 'provider' => $device->provider, 'name' => null]);
            $session->put('device_login', $hash);
        }
        if ($hash === $presented && $device->expires_at <= now()->addDays(self::DAYS - 1)->timestamp) {
            self::devices()->where('token_hash', $hash)->update(['expires_at' => now()->addDays(self::DAYS)->timestamp]);
            self::persist($request, $token);
        }
    }

    private static function persist(Request $request, string $token): void
    {
        // Laravel encrypts the host-only cookie. Neither JS nor the team cache sees the token.
        $secure = ! app()->environment('local') || $request->isSecure();
        Cookie::queue(new HttpCookie(self::COOKIE, $token, now()->addDays(self::DAYS), self::PATH, null, $secure, true, false, 'strict'));
    }

    private static function forgetCookie(): void
    {
        Cookie::queue(new HttpCookie(self::COOKIE, null, 1, self::PATH, null, ! app()->environment('local'), true, false, 'strict'));
    }

    public static function revoke(Request $request): void
    {
        $hash = $request->session()->pull('device_login');
        $token = $request->cookie(self::COOKIE);
        if (! $hash && self::native($request) && is_string($token)) {
            $hash = hash('sha256', $token);
        }
        if ($hash) {
            self::devices()->where('token_hash', $hash)->delete();
        }
        if ($hash || $request->hasCookie(self::COOKIE)) {
            self::forgetCookie();
        }
    }

    public static function revokeAll(string $account): void
    {
        self::devices()->where('account', $account)->delete();
    }
}
