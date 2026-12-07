<?php

namespace Modules\Intelligence\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CLA-407 — this Google Cloud project's organization policy blocks
 * creating or using a plain API key (`?key=...`) for the Generative
 * Language API (Gemini): any key with Gemini access must be bound to a
 * service account. This exchanges a dedicated service account's JSON
 * credentials for a short-lived OAuth2 access token (JWT-bearer flow,
 * RFC 7523) so callers authenticate via `Authorization: Bearer` instead.
 *
 * Single shared implementation — every place in the app that calls Gemini
 * (GeminiService plus the handful of services/jobs that built their own
 * HTTP calls) goes through this instead of duplicating JWT signing.
 */
class GoogleServiceAccountAuthService
{
    // CLA-407 — the plain Generative Language API ("Gemini API for
    // developers") rejects service-account OAuth2 tokens outright ("Access
    // to Gemini API is restricted with service accounts. Use authorization
    // keys instead.", confirmed against the real API) — only Vertex AI
    // supports OAuth2/service-account auth natively, hence cloud-platform.
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    /**
     * CLA-780 S6: hard cap (seconds) of the token exchange request. It is the OAuth allowance in
     * the translation job's worst-case time budget (TranslateModelAttributesJob), so the budget
     * is true: a cold token fetch can never take longer than this.
     */
    public const TOKEN_TIMEOUT_SECONDS = 10;

    private const CACHE_KEY = 'google_service_account_access_token';

    // Google tokens are valid for 3600s; refresh a bit early so a request
    // never starts with a token that expires mid-flight.
    private const CACHE_TTL_SECONDS = 3000;

    public function getAccessToken(): ?string
    {
        // CLA-737 S1: no Throwable escapes. Only the exception class is ever
        // logged (messages can carry the credential path, key or token).
        try {
            $cached = Cache::get(self::CACHE_KEY);
        } catch (Throwable $e) {
            Log::error('GoogleServiceAccountAuthService: token cache read failure.', ['exception' => $e::class]);
            $cached = null;
        }

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $token = $this->mintAccessToken();
        } catch (Throwable $e) {
            Log::error('GoogleServiceAccountAuthService: token minting failure.', ['exception' => $e::class]);

            return null;
        }

        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            Cache::put(self::CACHE_KEY, $token, self::CACHE_TTL_SECONDS);
        } catch (Throwable $e) {
            // A failed write must neither lose nor leak the minted token.
            Log::error('GoogleServiceAccountAuthService: token cache write failure.', ['exception' => $e::class]);
        }

        return $token;
    }

    private function mintAccessToken(): ?string
    {
        $path = config('services.gemini.service_account_path');

        if (empty($path) || ! is_readable($path)) {
            Log::error('GoogleServiceAccountAuthService: service account file missing or unreadable.', ['configured' => ! empty($path)]);

            return null;
        }

        $credentials = json_decode((string) file_get_contents($path), true);
        $clientEmail = $credentials['client_email'] ?? null;
        $privateKey = $credentials['private_key'] ?? null;
        $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        if (! $clientEmail || ! $privateKey) {
            Log::error('GoogleServiceAccountAuthService: service account file is missing client_email/private_key.');

            return null;
        }

        $jwt = $this->buildSignedJwt($clientEmail, $privateKey, $tokenUri);

        if ($jwt === null) {
            return null;
        }

        try {
            $response = Http::asForm()->timeout(self::TOKEN_TIMEOUT_SECONDS)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);
        } catch (Throwable $e) {
            // CLA-737 S1: a transport failure never escapes; only the class
            // is logged (the message can carry hosts or request details).
            Log::error('GoogleServiceAccountAuthService: token exchange transport failure.', ['exception' => $e::class]);

            return null;
        }

        if ($response->failed()) {
            Log::error('GoogleServiceAccountAuthService: token exchange failed.', ['status' => $response->status()]);

            return null;
        }

        $token = $response->json('access_token');

        return is_string($token) && $token !== '' ? $token : null;
    }

    private function buildSignedJwt(string $clientEmail, string $privateKey, string $tokenUri): ?string
    {
        $now = time();

        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $clientEmail,
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ];

        $signingInput = $this->base64UrlEncode(json_encode($header))
            .'.'.$this->base64UrlEncode(json_encode($claims));

        $signature = '';
        $signed = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        if (! $signed) {
            Log::error('GoogleServiceAccountAuthService: failed to sign JWT with service account private key.');

            return null;
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
