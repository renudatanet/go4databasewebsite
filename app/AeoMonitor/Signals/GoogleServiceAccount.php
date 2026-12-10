<?php

namespace App\AeoMonitor\Signals;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * An access token for Google's read-only APIs from a service account's JSON
 * key (signed JWT, RS256). The token is cached for its lifetime minus a minute.
 * The key itself is stored encrypted in Settings and never leaves the server.
 */
final class GoogleServiceAccount
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** @var array{client_email: string, private_key: string} */
    private array $key;

    public function __construct(string $json, private Cache $cache)
    {
        $key = json_decode($json, true);
        if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('The Google service account key is not a valid JSON key file.');
        }
        $this->key = $key;
    }

    public function email(): string
    {
        return $this->key['client_email'];
    }

    public function token(string $scope): string
    {
        $cacheKey = 'aeo-google-token:' . sha1($this->key['client_email'] . $scope);

        if (is_string($token = $this->cache->get($cacheKey))) {
            return $token;
        }
        $now = time();
        $jwt = $this->jwt(['iss' => $this->key['client_email'], 'scope' => $scope, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600]);
        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]);
        $token = $response->json('access_token');
        if (!$response->successful() || !is_string($token)) {
            throw new RuntimeException('Google refused the service account: ' . ($response->json('error_description') ?? $response->json('error') ?? 'HTTP ' . $response->status()));
        }
        $this->cache->put($cacheKey, $token, max(60, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    /** @param array<string, mixed> $claims */
    private function jwt(array $claims): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part, JSON_UNESCAPED_SLASHES)), '+/', '-_'), '=');
        $input = $encode(['alg' => 'RS256', 'typ' => 'JWT']) . '.' . $encode($claims);
        $signature = '';
        if (!openssl_sign($input, $signature, $this->key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The service account private key could not sign (is the key complete?).');
        }

        return $input . '.' . rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}
