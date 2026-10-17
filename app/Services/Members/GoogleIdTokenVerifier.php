<?php

namespace App\Services\Members;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifies the ID token Google One Tap hands the browser. Only the signature,
 * issuer, audience, expiry and email_verified matter; no client secret is involved.
 */
class GoogleIdTokenVerifier
{
    private const CERTS_CACHE_KEY = 'members:google_certs';

    /**
     * @return array{sub: string, email: ?string, name: ?string}|null null when the token is not valid
     */
    public function verify(string $idToken): ?array
    {
        $clientId = (string) config('members.google.client_id');

        if ($clientId === '' || $idToken === '') {
            return null;
        }

        try {
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($this->certs()));
        } catch (Throwable $e) {
            // Google rotates keys; a token signed with a key we haven't cached yet
            // deserves one retry with fresh certs before it's rejected.
            if (! Cache::has(self::CERTS_CACHE_KEY.':refreshed')) {
                Cache::put(self::CERTS_CACHE_KEY.':refreshed', true, now()->addMinutes(5));
                Cache::forget(self::CERTS_CACHE_KEY);

                return $this->verify($idToken);
            }

            Log::info('Google ID token rejected: '.$e->getMessage());

            return null;
        }

        $issuers = (array) config('members.google.issuers');

        if (! in_array($claims['iss'] ?? null, $issuers, true)
            || ($claims['aud'] ?? null) !== $clientId
            || empty($claims['sub'])
            || ($claims['email_verified'] ?? false) !== true) {
            return null;
        }

        return [
            'sub' => (string) $claims['sub'],
            'email' => $claims['email'] ?? null,
            'name' => $claims['name'] ?? null,
        ];
    }

    /** Google's public signing keys (JWKS), cached for as long as Google says they're valid. */
    private function certs(): array
    {
        $cached = Cache::get(self::CERTS_CACHE_KEY);

        if ($cached) {
            return $cached;
        }

        $response = Http::timeout(5)->get(config('members.google.certs_url'))->throw();

        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $m);
        $ttl = max(60, (int) ($m[1] ?? 3600));

        $keys = $response->json();
        Cache::put(self::CERTS_CACHE_KEY, $keys, now()->addSeconds($ttl));

        return $keys;
    }
}
