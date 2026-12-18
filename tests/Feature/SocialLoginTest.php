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
        config(['services.google.client_id' => 'web-client', 'services.apple.client_id' => 'ios-app']);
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
        $payload = ['id_token' => $this->token(['nonce' => $initial->json('nonce')])];
        $login = $this->postJson('/endpoints/auth/google', $payload)->assertOk()
            ->assertJsonPath('account.provider', 'google')->assertJsonMissingPath('id_token');
        $this->assertNotSame($initial->json('csrf'), $login->json('csrf'));
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account.id', $login->json('account.id'));
        $this->postJson('/endpoints/auth/logout')->assertOk()->assertJsonPath('account', null);
        $this->postJson('/endpoints/auth/google', $payload)->assertUnauthorized();
        $this->getJson('/endpoints/auth/session')->assertJsonPath('account', null);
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
