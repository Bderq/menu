<?php

namespace Tests\Feature\Members\Concerns;

use App\Http\Middleware\TrackVisitor;
use App\Models\Store;
use App\Models\Visitor;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * A local RSA key stands in for Google's: its public half is served as the
 * JWKS, its private half signs the ID tokens tests hand to /api/member/google.
 */
trait FakesGoogle
{
    protected const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1';

    protected const CLIENT_ID = 'test-client.apps.googleusercontent.com';

    private static ?\OpenSSLAsymmetricKey $googleKey = null;

    protected function fakeGoogle(): void
    {
        config(['members.google.client_id' => self::CLIENT_ID]);

        self::$googleKey ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $rsa = openssl_pkey_get_details(self::$googleKey)['rsa'];
        $b64 = fn (string $bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

        Http::preventStrayRequests();
        Http::fake([
            'www.googleapis.com/oauth2/v3/certs' => Http::response(
                ['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]],
                200,
                ['Cache-Control' => 'public, max-age=20000'],
            ),
        ]);
    }

    protected function googleToken(array $overrides = []): string
    {
        openssl_pkey_export(self::$googleKey, $pem);

        return JWT::encode(array_merge([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'sub' => '1100000000001',
            'email' => 'ali@example.com',
            'email_verified' => true,
            'name' => 'Ali Veli',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $overrides), $pem, 'RS256', 'k1');
    }

    /** Open the menu once so the device gets its visitor cookie; returns that visitor. */
    protected function device(string $slug = 'gorukle'): Visitor
    {
        Store::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug), 'theme_color' => '#ffb000']);

        // A fresh phone: forget cookies earlier requests left on the test client.
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];

        $this->withHeader('User-Agent', self::UA)->get('/'.$slug);

        return Visitor::where('is_anonymous', false)->latest('id')->firstOrFail();
    }

    protected function asDevice(Visitor $visitor): static
    {
        $this->defaultCookies = [];

        return $this->withCredentials()->withHeader('User-Agent', self::UA)->withCookie(TrackVisitor::COOKIE, $visitor->uuid);
    }

    protected function login(Visitor $visitor, array $claims = []): TestResponse
    {
        return $this->asDevice($visitor)->postJson('/api/member/google', [
            'credential' => $this->googleToken($claims),
            'notice_accepted' => true,
        ]);
    }
}
