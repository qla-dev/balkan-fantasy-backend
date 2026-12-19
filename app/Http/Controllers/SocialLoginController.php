<?php

namespace App\Http\Controllers;

use App\Services\DeviceLogin;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        DeviceLogin::resume($request);

        return $this->sessionResponse($request);
    }

    private function sessionResponse(Request $request): JsonResponse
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

        $name = is_string($claims->name ?? null) ? trim($claims->name) : '';
        if ($name === '') {
            $name = $this->joinName($claims->given_name ?? null, $claims->family_name ?? null);
        }

        DeviceLogin::revoke($request);
        $request->session()->regenerate(true);
        $request->session()->put('manager', [
            'id' => hash('sha256', $provider.':'.$claims->sub),
            'provider' => $provider,
            'name' => $name !== '' ? mb_substr($name, 0, 80) : null,
        ]);

        DeviceLogin::remember($request);

        return $this->sessionResponse($request);
    }

    // Apple's name scope requires form_post. Older clients return the token in a fragment.
    // The opener owns the session and verifies the token before using the name as a hint.
    public function appleCallback(Request $request): Response
    {
        $nonce = base64_encode(random_bytes(18));
        $posted = null;
        if ($request->isMethod('post')) {
            $posted = array_filter($request->only(['state', 'id_token', 'error']), 'is_string');
            $user = $request->post('user');
            $details = is_string($user) ? json_decode($user, true) : null;
            $posted['name'] = mb_substr($this->joinName(
                $details['name']['firstName'] ?? null, $details['name']['lastName'] ?? null
            ), 0, 80);
        }

        return response()->view('apple-callback', compact('nonce', 'posted'))->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-$nonce'; base-uri 'none'; frame-ancestors 'none'",
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function joinName(mixed $first, mixed $last): string
    {
        return trim(implode(' ', array_map('trim', array_filter([$first, $last], 'is_string'))));
    }

    public function logout(Request $request): JsonResponse
    {
        DeviceLogin::revoke($request);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->sessionResponse($request);
    }

    private function nonce(Request $request): string
    {
        return hash('sha256', $request->session()->token());
    }
}
