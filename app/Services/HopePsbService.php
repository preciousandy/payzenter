<?php

namespace App\Services;

use App\Helpers\SettingHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HopePsbService
{
    public function getBaseUrl(): string
    {
        $url = SettingHelper::get(
            SettingHelper::HOPEPSB_BASE_URL,
            config('services.hopepsb.base_url', env('HOPEPSB_BASE_URL', 'https://thirdpartyapi.hopepsbank.com'))
        );

        return rtrim((string) $url, '/');
    }

    public function getClientKey(): string
    {
        return trim((string) SettingHelper::get(
            SettingHelper::HOPEPSB_CLIENT_KEY,
            config('services.hopepsb.client_key', env('HOPEPSB_CLIENT_KEY', ''))
        ));
    }

    /**
     * Hope PSB provides the Client Secret in Base64-encoded format and requires it
     * to be decoded before sending to /clients/v1/auth/_login.
     */
    public function getDecodedClientSecret(): string
    {
        $raw = trim((string) SettingHelper::get(
            SettingHelper::HOPEPSB_CLIENT_SECRET,
            config('services.hopepsb.client_secret', env('HOPEPSB_CLIENT_SECRET', ''))
        ));

        if ($raw === '') {
            return '';
        }

        // Decode Base64 if it is valid Base64 and decodes to printable ASCII
        $decoded = base64_decode($raw, true);
        if ($decoded !== false && $decoded !== '' && base64_encode($decoded) === $raw && preg_match('/^[\x20-\x7E]+$/', $decoded)) {
            return $decoded;
        }

        return $raw;
    }

    public function getClientId(): int
    {
        return (int) SettingHelper::get(
            SettingHelper::HOPEPSB_CLIENT_ID,
            config('services.hopepsb.client_id', env('HOPEPSB_CLIENT_ID', 30))
        );
    }

    public function getProductCode(): string
    {
        return trim((string) SettingHelper::get(
            SettingHelper::HOPEPSB_PRODUCT_CODE,
            config('services.hopepsb.product_code', env('HOPEPSB_PRODUCT_CODE', ''))
        ));
    }

    public function getAccountType(): int
    {
        return (int) SettingHelper::get(
            SettingHelper::HOPEPSB_ACCOUNT_TYPE,
            config('services.hopepsb.account_type', env('HOPEPSB_ACCOUNT_TYPE', 1))
        );
    }

    public function getBankName(): string
    {
        return (string) SettingHelper::get(
            SettingHelper::HOPEPSB_BANK_NAME,
            config('services.hopepsb.bank_name', env('HOPEPSB_BANK_NAME', 'HopePSB'))
        );
    }

    public function getBankCode(): string
    {
        return (string) SettingHelper::get(
            SettingHelper::HOPEPSB_BANK_CODE,
            config('services.hopepsb.bank_code', env('HOPEPSB_BANK_CODE', '120002'))
        );
    }

    public function isEnabled(): bool
    {
        return SettingHelper::isHopePsbEnabled();
    }

    public function isConfigured(): bool
    {
        return $this->getBaseUrl() !== ''
            && $this->getClientKey() !== ''
            && $this->getDecodedClientSecret() !== '';
    }

    /**
     * Authenticate with Hope PSB (/clients/v1/auth/_login).
     * Access tokens expire after 60 seconds, so we cache for 45 seconds.
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $cacheKey = 'hopepsb_access_token_' . md5($this->getClientKey() . '|' . $this->getClientId());

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if (!$this->isConfigured()) {
            throw new \Exception('Hope PSB API credentials are not configured.');
        }

        $url = $this->getBaseUrl() . '/clients/v1/auth/_login';

        $res = Http::timeout(30)
            ->acceptJson()
            ->asJson()
            ->post($url, [
                'clientKey' => $this->getClientKey(),
                'clientSecret' => $this->getDecodedClientSecret(),
                'clientId' => $this->getClientId(),
                'rememberMe' => true,
            ]);

        $json = $res->json();

        Log::info('HopePSB auth/_login response', [
            'status' => $res->status(),
            'successful' => $res->successful(),
            'has_token' => !empty($json['accessToken'] ?? $json['token'] ?? $json['access_token'] ?? ($json['data']['accessToken'] ?? $json['data']['token'] ?? $json['data']['access_token'] ?? null)),
        ]);

        if (!$res->successful()) {
            $msg = is_array($json) ? ($json['message'] ?? $json['error'] ?? $json['status'] ?? $res->body()) : $res->body();
            throw new \Exception('Hope PSB authentication failed (HTTP ' . $res->status() . '): ' . $msg);
        }

        $token = $json['accessToken']
            ?? $json['token']
            ?? $json['access_token']
            ?? ($json['data']['accessToken'] ?? $json['data']['token'] ?? $json['data']['access_token'] ?? null);

        if (!is_string($token) || trim($token) === '') {
            throw new \Exception('Hope PSB authentication did not return an access token.');
        }

        // Token expires in 60 seconds per Hope PSB docs; cache safely for 45 seconds.
        Cache::put($cacheKey, $token, 45);

        return $token;
    }

    /**
     * Perform an authenticated request with automatic 1-time token refresh on 401.
     */
    private function authorizedRequest(string $method, string $path, array $payload = []): array
    {
        $url = $this->getBaseUrl() . $path;
        $token = $this->getAccessToken();

        $send = function (string $bearer) use ($method, $url, $payload) {
            $req = Http::timeout(30)
                ->acceptJson()
                ->asJson()
                ->withToken($bearer);

            return strtoupper($method) === 'GET'
                ? $req->get($url, $payload)
                : $req->post($url, $payload);
        };

        $res = $send($token);

        if ($res->status() === 401) {
            $token = $this->getAccessToken(true);
            $res = $send($token);
        }

        $json = $res->json();

        Log::info('HopePSB API call', [
            'method' => $method,
            'path' => $path,
            'status' => $res->status(),
            'successful' => $res->successful(),
            'response' => $json ?? $res->body(),
        ]);

        if (!$res->successful()) {
            $msg = is_array($json) ? ($json['message'] ?? $json['error'] ?? $json['responseMessage'] ?? $res->body()) : $res->body();
            throw new \Exception('Hope PSB error (HTTP ' . $res->status() . '): ' . $msg);
        }

        if (is_array($json) && array_key_exists('success', $json) && $json['success'] === false) {
            throw new \Exception($json['message'] ?? $json['responseMessage'] ?? 'Hope PSB request failed');
        }

        return is_array($json) ? $json : ['raw' => $res->body()];
    }

    /**
     * Create a customer sub-account / virtual wallet (/clients/v1/accounts).
     */
    public function createVirtualAccount(array $payload): array
    {
        return $this->authorizedRequest('POST', '/clients/v1/accounts', $payload);
    }

    /**
     * Verify BVN identity (/clients/v1/identity/bvn/single).
     */
    public function verifyBvn(string $bvn, string $phone, string $dateOfBirth): array
    {
        return $this->authorizedRequest('POST', '/clients/v1/identity/bvn/single', [
            'nin' => null,
            'bvn' => $bvn,
            'surname' => null,
            'phone' => $phone,
            'dateOfBirth' => $dateOfBirth,
        ]);
    }

    /**
     * Verify NIN identity (/clients/v1/identity/nin/single).
     */
    public function verifyNin(string $nin, string $phone, string $dateOfBirth): array
    {
        return $this->authorizedRequest('POST', '/clients/v1/identity/nin/single', [
            'nin' => $nin,
            'bvn' => null,
            'surname' => null,
            'phone' => $phone,
            'dateOfBirth' => $dateOfBirth,
        ]);
    }

    /**
     * Get sub-account balance (/clients/v1/accounts/{accountNumber}/_balance).
     */
    public function getBalance(string $accountNumber): array
    {
        return $this->authorizedRequest('GET', '/clients/v1/accounts/' . urlencode($accountNumber) . '/_balance');
    }

    /**
     * Get sub-account credit transaction history (/clients/v1/transactions/{accountNumber}/_history).
     */
    public function getTransactionHistory(string $accountNumber): array
    {
        return $this->authorizedRequest('GET', '/clients/v1/transactions/' . urlencode($accountNumber) . '/_history');
    }
}

