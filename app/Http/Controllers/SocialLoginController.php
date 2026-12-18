<?php

namespace App\Http\Controllers;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SocialLoginController extends Controller
{
    private const PROVIDERS = [
        'google' => [
            'keys' => 'https://www.googleapis.com/oauth2/v3/certs',
            'issuers' => ['accounts.google.com', 'https://accounts.google.com'],
        ],
        'apple' => [
            'keys' => 'https://appleid.apple.com/auth/keys',
            'issuers' => ['https://appleid.apple.com'],
        ],
    ];

    public function session(Request $request): JsonResponse
    {
        return response()->json([
            'account' => $request->session()->get('manager'),
            'csrf' => $request->session()->token(),
            'nonce' => $this->nonce($request),
            'googleClientId' => config('services.google.client_id') ?: null,
            'appleWebClientId' => config('services.apple.web_client_id') ?: null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function login(Request $request, string $provider): JsonResponse
    {
        $token = $request->validate(['id_token' => ['required', 'string', 'max:8192']])['id_token'];
        // Apple issues browser tokens to the Services ID and iOS tokens to the bundle ID.
        $audience = $provider === 'apple' && $request->hasHeader('Origin')
            ? config('services.apple.web_client_id')
            : config("services.$provider.client_id");
        abort_unless(filled($audience), 503, 'Sign-in provider is not configured.');
        $config = self::PROVIDERS[$provider];

        try {
            $keys = Cache::remember("social-login:$provider:keys", 900, function () use ($config) {
                return Http::acceptJson()->timeout(6)->get($config['keys'])->throw()->json();
            });
            $claims = JWT::decode($token, JWK::parseKeySet($keys, 'RS256'));
        } catch (ConnectionException|RequestException) {
            abort(503, 'Sign-in provider unavailable.');
        } catch (\InvalidArgumentException|\UnexpectedValueException|\DomainException) {
            abort(401, 'Invalid identity token.');
        }

        abort_unless(
            in_array($claims->iss ?? null, $config['issuers'], true)
            && ($claims->aud ?? null) === $audience
            && is_int($claims->exp ?? null) && $claims->exp > time()
            && is_int($claims->iat ?? null) && $claims->iat <= time()
            && is_string($claims->sub ?? null) && $claims->sub !== '',
            401, 'Invalid identity token.'
        );

        // The native Google SDK does not accept a nonce. Apple and browser sign-ins do.
        if ($provider === 'apple' || $request->hasHeader('Origin') || isset($claims->nonce)) {
            abort_unless(($claims->nonce ?? null) === $this->nonce($request), 401, 'Invalid sign-in challenge.');
        }

        $request->session()->regenerate(true);
        $request->session()->put('manager', [
            'id' => hash('sha256', $provider.':'.$claims->sub),
            'provider' => $provider,
        ]);

        return $this->session($request);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->session($request);
    }

    private function nonce(Request $request): string
    {
        return hash('sha256', $request->session()->token());
    }
}
