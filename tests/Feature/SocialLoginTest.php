<?php

namespace Tests\Feature;

use App\Services\DeviceLogin;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    private OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.google.client_id' => 'web-client',
            'services.apple.client_id' => 'ios-app',
            'services.apple.web_client_id' => 'apple-service',
        ]);
        Http::preventStrayRequests();
        $options = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // Windows PHP distributions may ship openssl.cnf outside the default search path.
        $config = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (! getenv('OPENSSL_CONF') && is_file($config)) {
            $options['config'] = $config;
        }
        $this->key = openssl_pkey_new($options);
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        $keys = ['keys' => [[
            'kid' => 'testing', 'kty' => 'RSA', 'alg' => 'RS256',
            'n' => JWT::urlsafeB64Encode($rsa['n']), 'e' => JWT::urlsafeB64Encode($rsa['e']),
        ]]];
        Http::fake([
            'https://www.googleapis.com/oauth2/v3/certs' => Http::response($keys),
            'https://appleid.apple.com/auth/keys' => Http::response($keys),
        ]);
    }

    private function token(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'https://accounts.google.com', 'aud' => 'web-client', 'sub' => 'manager-1',
            'iat' => time() - 5, 'exp' => time() + 120,
        ], $this->key, 'RS256', 'testing');
    }

    private function reopen(array $cookies, string $client = 'ios'): void
    {
        $this->app['session.store']->flush();
        Cookie::flushQueuedCookies();
        $this->unencryptedCookies = [];
        $this->withCredentials()->withUnencryptedCookies($cookies)->withHeader('X-Balkan-Client', $client);
    }

    public function test_ios_restores_apple_login_with_a_new_session_and_logout_prevents_reuse(): void
    {
        $this->withHeader('X-Balkan-Client', 'ios');
        $initial = $this->getJson('/endpoints/auth/session')->assertCookieMissing(DeviceLogin::COOKIE);
        $token = $this->token(['iss' => 'https://appleid.apple.com', 'aud' => 'ios-app', 'nonce' => $initial->json('nonce')]);
        $login = $this->postJson('/endpoints/auth/apple', ['id_token' => $token])->assertOk();
        $account = $login->json('account.id');
        $cookie = $login->getCookie(DeviceLogin::COOKIE, false);
        $this->assertTrue($cookie->isSecure() && $cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertSame('/endpoints/auth', $cookie->getPath());
        $this->assertNull($cookie->getDomain());
        $this->assertEqualsWithDelta(now()->addDays(365)->timestamp, $cookie->getExpiresTime(), 5);
        $raw = $login->getCookie(DeviceLogin::COOKIE)->getValue();
        $login->assertDontSee($raw)->assertDontSee($token);
        $this->assertDatabaseHas('fantasy_device_logins', ['account' => $account, 'token_hash' => hash('sha256', $raw)]);
        $device = [DeviceLogin::COOKIE => $cookie->getValue()];
        $this->travel(121)->minutes();
        $this->reopen($device);
        $restored = $this->getJson('/endpoints/auth/session')->assertOk()->assertJsonPath('account.id', $account)
            ->assertJsonPath('account.provider', 'apple');
        $this->assertNotSame($login->json('csrf'), $restored->json('csrf'));
        $this->postJson('/endpoints/fantasy/sync', ['team' => 'Stars'])->assertOk();
        $this->postJson('/endpoints/auth/logout')->assertOk()->assertCookieExpired(DeviceLogin::COOKIE)
            ->assertJsonPath('account', null);
        $this->assertDatabaseCount('fantasy_device_logins', 0);
        $this->reopen($device);
        $this->getJson('/endpoints/auth/session')->assertOk()->assertJsonPath('account', null);
    }

    public function test_android_restores_a_valid_existing_session_and_renews_the_device_cookie(): void
    {
        $login = $this->postJson('/endpoints/auth/google', ['id_token' => $this->token()])
            ->assertOk()->assertCookieMissing(DeviceLogin::COOKIE);
        $this->withHeader('X-Balkan-Client', 'android');
        $upgrade = $this->getJson('/endpoints/auth/session')->assertOk();
        $device = [DeviceLogin::COOKIE => $upgrade->getCookie(DeviceLogin::COOKIE, false)->getValue()];
        $this->travel(300)->days();
        $this->reopen($device, 'android');
        $renewed = $this->getJson('/endpoints/auth/session')->assertJsonPath('account.id', $login->json('account.id'))
            ->assertJsonPath('account.provider', 'google')->assertCookie(DeviceLogin::COOKIE);
        $this->assertDatabaseCount('fantasy_device_logins', 1);
        $this->travel(90)->days();
        $this->reopen([DeviceLogin::COOKIE => $renewed->getCookie(DeviceLogin::COOKIE, false)->getValue()], 'android');
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account.id', $login->json('account.id'));
        $this->travel(366)->days();
        $this->reopen($device, 'android');
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null)->assertCookieExpired(DeviceLogin::COOKIE);
    }

    public function test_an_expired_session_requires_a_fresh_csrf_token_before_syncing(): void
    {
        // Exercise the same CSRF checks as a phone returning from the background.
        $this->app->instance(ValidateCsrfToken::class, new class($this->app, $this->app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->withSession(['manager' => ['id' => hash('sha256', 'apple:demo'), 'provider' => 'apple']]);
        $initial = $this->withHeader('X-Balkan-Client', 'ios')->getJson('/endpoints/auth/session')->assertOk();
        $device = [DeviceLogin::COOKIE => $initial->getCookie(DeviceLogin::COOKIE, false)->getValue()];
        $this->travel(121)->minutes();
        $this->reopen($device);
        $this->withHeader('X-CSRF-TOKEN', $initial->json('csrf'))
            ->postJson('/endpoints/fantasy/sync', ['team' => 'Stars'])->assertStatus(419);
        $this->assertDatabaseCount('fantasy_managers', 0);
        $this->reopen($device);
        $restored = $this->getJson('/endpoints/auth/session')->assertOk();
        $session = config('session.cookie');
        $this->reopen([$session => $restored->getCookie($session, false)->getValue()]);
        $this->withHeader('X-CSRF-TOKEN', $restored->json('csrf'))
            ->postJson('/endpoints/fantasy/sync', ['team' => 'Stars'])->assertOk();
        $this->assertDatabaseCount('fantasy_managers', 1);
    }

    public function test_logout_only_revokes_one_device_but_profile_deletion_revokes_all_devices(): void
    {
        $devices = [];
        foreach (['ios', 'android', 'ios'] as $platform) {
            $this->reopen([], $platform);
            $response = $this->postJson('/endpoints/auth/google', ['id_token' => $this->token()])->assertOk();
            $devices[] = [
                DeviceLogin::COOKIE => $response->getCookie(DeviceLogin::COOKIE, false)->getValue(),
                config('session.cookie') => $response->getCookie(config('session.cookie'), false)->getValue(),
            ];
        }
        $this->assertDatabaseCount('fantasy_device_logins', 3);
        $this->postJson('/endpoints/auth/logout')->assertOk();
        $this->assertDatabaseCount('fantasy_device_logins', 2);
        $this->reopen($devices[1], 'android');
        $this->postJson('/endpoints/fantasy/sync', ['team' => 'Stars'])->assertOk();
        $this->postJson('/endpoints/auth/delete-profile', ['confirmed' => true])->assertOk()->assertJsonPath('account', null);
        $this->assertDatabaseCount('fantasy_device_logins', 0);
        $this->reopen($devices[0]);
        $this->postJson('/endpoints/fantasy/sync', ['team' => 'Old'])->assertUnauthorized();
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
        $this->assertDatabaseCount('fantasy_managers', 0);
    }

    public function test_unrecognized_device_cookie_and_browser_cannot_restore_a_mobile_account(): void
    {
        $this->reopen([], 'android');
        $login = $this->postJson('/endpoints/auth/google', ['id_token' => $this->token()])->assertOk();
        $cookie = $login->getCookie(DeviceLogin::COOKIE, false)->getValue();
        $this->reopen([DeviceLogin::COOKIE => 'not-a-cookie']);
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
        $this->reopen([DeviceLogin::COOKIE => $cookie]);
        $this->withHeader('Sec-Fetch-Site', 'same-origin')->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
        $this->assertDatabaseCount('fantasy_device_logins', 1);
    }

    public function test_web_login_rotates_the_challenge_and_logout_clears_the_account(): void
    {
        $this->withHeader('Origin', 'http://localhost:8081')->withHeader('X-Balkan-Client', 'ios');
        $initial = $this->getJson('/endpoints/auth/session')->assertOk()
            ->assertJsonPath('account', null)->assertJsonPath('googleClientId', 'web-client');
        $payload = ['id_token' => $this->token(['nonce' => $initial->json('nonce'), 'name' => '  Amra Hodžić '])];
        $login = $this->postJson('/endpoints/auth/google', $payload)->assertOk()
            ->assertJsonPath('account.provider', 'google')->assertJsonPath('account.name', 'Amra Hodžić')
            ->assertJsonMissingPath('id_token')->assertCookieMissing(DeviceLogin::COOKIE);
        $this->assertNotSame($initial->json('csrf'), $login->json('csrf'));
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account.id', $login->json('account.id'))
            ->assertJsonPath('account.name', 'Amra Hodžić');
        $this->postJson('/endpoints/auth/logout')->assertOk()->assertJsonPath('account', null);
        $this->postJson('/endpoints/auth/google', $payload)->assertUnauthorized();
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
    }

    public function test_display_name_uses_signed_profile_fields_and_never_falls_back_to_email(): void
    {
        $this->postJson('/endpoints/auth/google', [
            'id_token' => $this->token(['given_name' => ' Ana ', 'family_name' => ' Marić ']),
        ])->assertOk()->assertJsonPath('account.name', 'Ana Marić');
        $this->postJson('/endpoints/auth/google', [
            'id_token' => $this->token(['email' => 'private@example.com']), 'name' => 'unverified',
        ])->assertOk()->assertJsonPath('account.name', null)->assertDontSee('private@example.com');
    }

    public function test_native_providers_are_distinct_and_apple_requires_the_nonce(): void
    {
        $google = $this->postJson('/endpoints/auth/google', ['id_token' => $this->token()])->assertOk();
        $nonce = $this->postJson('/endpoints/auth/logout')->assertOk()->json('nonce');
        $apple = ['iss' => 'https://appleid.apple.com', 'aud' => 'ios-app'];
        $this->postJson('/endpoints/auth/apple', ['id_token' => $this->token($apple)])->assertUnauthorized();
        $login = $this->postJson('/endpoints/auth/apple', ['id_token' => $this->token($apple + ['nonce' => $nonce])])
            ->assertOk()->assertJsonPath('account.provider', 'apple');
        $this->assertNotSame($google->json('account.id'), $login->json('account.id'));
    }

    public function test_web_apple_login_uses_the_services_id_and_the_current_session_challenge(): void
    {
        $session = $this->getJson('/endpoints/auth/session')->assertOk()
            ->assertJsonPath('appleWebClientId', 'apple-service');
        $claims = [
            'iss' => 'https://appleid.apple.com',
            'aud' => 'apple-service',
            'nonce' => $session->json('nonce'),
        ];
        $payload = ['id_token' => $this->token($claims)];
        $this->postJson('/endpoints/auth/apple', $payload)->assertUnauthorized();
        $this->withHeader('Origin', 'https://balkanfantasy.com');
        foreach ([
            ['aud' => 'ios-app'], ['aud' => 'another-service'], ['nonce' => null],
            ['nonce' => 'different'], ['iss' => 'https://accounts.google.com'],
        ] as $invalid) {
            $this->postJson('/endpoints/auth/apple', ['id_token' => $this->token($invalid + $claims)])
                ->assertUnauthorized();
        }
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
        $login = $this->postJson('/endpoints/auth/apple', $payload)->assertOk()
            ->assertJsonPath('account.provider', 'apple')->assertJsonMissingPath('id_token');
        $this->assertNotSame($session->json('nonce'), $login->json('nonce'));
        $this->assertSame(hash('sha256', 'apple:manager-1'), $login->json('account.id'));
        $this->postJson('/endpoints/auth/logout')->assertOk();
        $this->postJson('/endpoints/auth/apple', $payload)->assertUnauthorized();
    }

    public function test_apple_callback_runs_without_a_session_or_external_scripts(): void
    {
        $callback = $this->get('/endpoints/auth/apple/callback')->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('balkan-apple-login')->assertDontSee('/_expo/');
        $this->assertStringContainsString('no-store', $callback->headers->get('Cache-Control'));
        $this->assertEmpty($callback->headers->getCookies());
        preg_match('/<script nonce="([^"]+)">/', $callback->getContent(), $matches);
        $this->assertStringContainsString("script-src 'nonce-".$matches[1]."'", $callback->headers->get('Content-Security-Policy'));
    }

    public function test_apple_form_callback_forwards_only_the_login_and_escaped_name(): void
    {
        $result = $this->post('/endpoints/auth/apple/callback', [
            'state' => 'challenge|https://balkanfantasy.com', 'id_token' => 'fake-test-token',
            'code' => 'private-test-code',
            'user' => json_encode([
                'name' => ['firstName' => 'Ana', 'lastName' => 'Test</script><script>'],
                'email' => 'private@example.com',
            ]),
        ])->assertOk()->assertSee('Ana Test')->assertSee('fake-test-token')
            ->assertDontSee('private@example.com')->assertDontSee('private-test-code')
            ->assertDontSee('</script><script>', false);
        $this->assertEmpty($result->headers->getCookies());
        $this->post('/endpoints/auth/apple/callback', ['state' => 'test', 'id_token' => 'repeat-token'])
            ->assertOk()->assertSee('repeat-token')->assertDontSee('Ana Test');
    }

    public function test_invalid_credentials_never_establish_a_session(): void
    {
        $this->withHeader('Origin', 'http://localhost:8081');
        $nonce = $this->getJson('/endpoints/auth/session')->json('nonce');
        $this->postJson('/endpoints/auth/google')->assertUnprocessable();
        $this->postJson('/endpoints/auth/google', ['id_token' => $this->token()])->assertUnauthorized();
        $this->postJson('/endpoints/auth/google', ['id_token' => 'invalid'])->assertUnauthorized();
        foreach ([
            ['nonce' => 'wrong'], ['iss' => 'wrong'], ['aud' => 'wrong'], ['sub' => ''],
            ['iat' => time() + 60], ['exp' => time() - 60],
        ] as $claims) {
            $token = $this->token($claims + ['nonce' => $nonce]);
            $this->postJson('/endpoints/auth/google', ['id_token' => $token])->assertUnauthorized();
        }
        $token = $this->token(['nonce' => $nonce]);
        $tampered = substr($token, 0, strrpos($token, '.') + 1).'AAAA';
        $this->postJson('/endpoints/auth/google', ['id_token' => $tampered])->assertUnauthorized();
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
        Http::assertSentCount(1);
    }
}
