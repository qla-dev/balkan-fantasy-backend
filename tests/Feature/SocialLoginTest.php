<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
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

    public function test_web_login_rotates_the_challenge_and_logout_clears_the_account(): void
    {
        $this->withHeader('Origin', 'http://localhost:8081');
        $initial = $this->getJson('/endpoints/auth/session')->assertOk()
            ->assertJsonPath('account', null)->assertJsonPath('googleClientId', 'web-client');
        $payload = ['id_token' => $this->token(['nonce' => $initial->json('nonce'), 'name' => '  Amra Hodžić '])];
        $login = $this->postJson('/endpoints/auth/google', $payload)->assertOk()
            ->assertJsonPath('account.provider', 'google')->assertJsonPath('account.name', 'Amra Hodžić')
            ->assertJsonMissingPath('id_token');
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
