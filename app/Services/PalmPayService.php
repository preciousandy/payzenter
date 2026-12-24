<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PalmPayService
{
    public function createPayout(array $payload): array
    {
        $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
        if ($baseUrl === '') {
            throw new \Exception('PalmPay base URL not configured in .env (PALMPAY_BASE_URL)');
        }

        $appId = (string) env('PALMPAY_APP_ID', '');
        if ($appId === '') {
            throw new \Exception('PalmPay App ID not configured in .env (PALMPAY_APP_ID)');
        }

        $body = array_merge([
            'requestTime' => (int) floor(microtime(true) * 1000),
            'version' => 'V1.1',
            'nonceStr' => Str::random(32),
        ], $payload);

        $signature = $this->signBody($body);
        $this->logRequestOrigin('createPayout', $baseUrl . '/api/v2/merchant/payment/payout');

        Log::info('PalmPay createPayout request', [
            'url' => $baseUrl . '/api/v2/merchant/payment/payout',
            'payload_keys' => array_keys($body),
            'orderId' => $body['orderId'] ?? null,
            'payeeBankCode' => $body['payeeBankCode'] ?? null,
            'amount' => $body['amount'] ?? null,
        ]);

        $res = Http::withHeaders([
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
            'Authorization' => 'Bearer ' . $appId,
            'Signature' => $signature,
        ])->post($baseUrl . '/api/v2/merchant/payment/payout', $body);

        $json = $res->json();

        Log::info('PalmPay createPayout response', [
            'status' => $res->status(),
            'successful' => $res->successful(),
            'json' => $json,
        ]);

        if (!$res->successful()) {
            throw new \Exception($json['respMsg'] ?? ('HTTP ' . $res->status() . ': PalmPay payout request failed'));
        }

        if (($json['respCode'] ?? null) !== '00000000' && ($json['respCode'] ?? null) !== '00') {
            $msg = $json['respMsg'] ?? ($json['data']['errorMsg'] ?? ($json['message'] ?? 'PalmPay payout error'));
            throw new \Exception('PalmPay error (' . ($json['respCode'] ?? 'unknown') . '): ' . $msg);
        }

        return $json;
    }

    public function createOrder(array $payload): array
    {
        $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
        if ($baseUrl === '') {
            throw new \Exception('PalmPay base URL not configured');
        }

        $appId = (string) env('PALMPAY_APP_ID', '');
        if ($appId === '') {
            throw new \Exception('PalmPay app id not configured');
        }

        $body = array_merge([
            'requestTime' => (int) floor(microtime(true) * 1000),
            'version' => 'V1.1',
            'nonceStr' => Str::random(32),
        ], $payload);

        $signature = $this->signBody($body);
        $this->logRequestOrigin('createOrder', $baseUrl . '/api/v2/payment/merchant/createorder');

        Log::info('PalmPay createOrder request', [
            'url' => $baseUrl . '/api/v2/payment/merchant/createorder',
            'body_keys' => array_keys($body),
            'body' => $body,
        ]);

        $res = Http::withHeaders([
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
            'Authorization' => 'Bearer ' . $appId,
            'Signature' => $signature,
        ])->post($baseUrl . '/api/v2/payment/merchant/createorder', $body);

        $json = $res->json();

        Log::info('PalmPay createOrder response', [
            'status' => $res->status(),
            'successful' => $res->successful(),
            'json' => $json,
        ]);

        if (!$res->successful()) {
            throw new \Exception($json['respMsg'] ?? ('HTTP ' . $res->status() . ': PalmPay request failed'));
        }

        if (($json['respCode'] ?? null) !== '00000000' && ($json['respCode'] ?? null) !== '00') {
            throw new \Exception($json['respMsg'] ?? ('PalmPay error (respCode=' . ($json['respCode'] ?? 'unknown') . ')'));
        }

        return $json;
    }

    public function createVirtualAccount(array $payload): array
    {
        $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
        if ($baseUrl === '') {
            throw new \Exception('PalmPay base URL not configured');
        }

        $appId = (string) env('PALMPAY_APP_ID', '');
        if ($appId === '') {
            throw new \Exception('PalmPay app id not configured');
        }

        $body = array_merge([
            'requestTime' => (int) floor(microtime(true) * 1000),
            'version' => 'V2.0',
            'nonceStr' => Str::random(32),
        ], $payload);

        $signature = $this->signBody($body);
        $this->logRequestOrigin('createVirtualAccount', $baseUrl . '/api/v2/virtual/account/label/create');

        Log::info('PalmPay VA request', [
            'url' => $baseUrl . '/api/v2/virtual/account/label/create',
            'body_keys' => array_keys($body),
            'body' => $body,
        ]);

        $res = Http::withHeaders([
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
            'Authorization' => 'Bearer ' . $appId,
            'Signature' => $signature,
        ])->post($baseUrl . '/api/v2/virtual/account/label/create', $body);

        $json = $res->json();

        Log::info('PalmPay VA response', [
            'status' => $res->status(),
            'successful' => $res->successful(),
            'json' => $json,
        ]);

        if (!$res->successful()) {
            throw new \Exception($json['respMsg'] ?? ('HTTP ' . $res->status() . ': PalmPay virtual account request failed'));
        }

        if (($json['respCode'] ?? null) !== '00000000' && ($json['respCode'] ?? null) !== '00') {
            throw new \Exception($json['respMsg'] ?? ('PalmPay error (respCode=' . ($json['respCode'] ?? 'unknown') . ')'));
        }

        return $json;
    }

    public function queryPayoutStatus(array $payload): array
    {
        $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
        if ($baseUrl === '') {
            throw new \Exception('PalmPay base URL not configured');
        }

        $appId = (string) env('PALMPAY_APP_ID', '');
        if ($appId === '') {
            throw new \Exception('PalmPay app id not configured');
        }

        $body = array_merge([
            'requestTime' => (int) floor(microtime(true) * 1000),
            'version' => 'V1.1',
            'nonceStr' => Str::random(32),
        ], $payload);

        $signature = $this->signBody($body);
        $this->logRequestOrigin('queryPayoutStatus', $baseUrl . '/api/v2/merchant/payment/queryPayStatus');

        $res = Http::withHeaders([
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
            'Authorization' => 'Bearer ' . $appId,
            'Signature' => $signature,
        ])->post($baseUrl . '/api/v2/merchant/payment/queryPayStatus', $body);

        $json = $res->json();

        if (!$res->successful()) {
            throw new \Exception($json['respMsg'] ?? 'PalmPay payout status request failed');
        }

        if (($json['respCode'] ?? null) !== '00000000') {
            throw new \Exception($json['respMsg'] ?? ($json['data']['errorMsg'] ?? 'PalmPay payout status error'));
        }

        return $json;
    }

    public function queryOrderStatus(array $payload): array
    {
        $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
        if ($baseUrl === '') {
            throw new \Exception('PalmPay base URL not configured');
        }

        $appId = (string) env('PALMPAY_APP_ID', '');
        if ($appId === '') {
            throw new \Exception('PalmPay app id not configured');
        }

        $body = array_merge([
            'requestTime' => (int) floor(microtime(true) * 1000),
            'version' => 'V1.1',
            'nonceStr' => Str::random(32),
        ], $payload);

        $signature = $this->signBody($body);
        $this->logRequestOrigin('queryOrderStatus', $baseUrl . '/api/v2/payment/merchant/order/queryStatus');

        $res = Http::withHeaders([
            'Accept' => 'application/json, text/plain, */*',
            'Content-Type' => 'application/json',
            'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
            'Authorization' => 'Bearer ' . $appId,
            'Signature' => $signature,
        ])->post($baseUrl . '/api/v2/payment/merchant/order/queryStatus', $body);

        $json = $res->json();

        if (!$res->successful()) {
            throw new \Exception($json['respMsg'] ?? 'PalmPay request failed');
        }

        if (($json['respCode'] ?? null) !== '00000000') {
            throw new \Exception($json['respMsg'] ?? 'PalmPay error');
        }

        return $json;
    }

    private function getSigningString(array $params): string
    {
        $filtered = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed === '') {
                    continue;
                }
                $filtered[$key] = $trimmed;
                continue;
            }

            if (is_bool($value)) {
                $filtered[$key] = $value ? 'true' : 'false';
                continue;
            }

            if (is_array($value)) {
                if ($value === []) {
                    continue;
                }
                $filtered[$key] = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                continue;
            }

            $filtered[$key] = $value;
        }

        ksort($filtered, SORT_STRING);

        $pairs = [];
        foreach ($filtered as $key => $value) {
            $pairs[] = $key . '=' . $value;
        }

        return implode('&', $pairs);
    }

    private function md5DigestString(array $params): string
    {
        return strtoupper(md5($this->getSigningString($params)));
    }

    public function verifyWebhook(array $params, string $signature): bool
    {
        $publicKey = (string) env('PALMPAY_PLATFORM_PUBLIC_KEY', '');
        if ($publicKey === '') {
            return false;
        }

        try {
            $normalizedSignature = urldecode($signature);
            $md5Str = $this->md5DigestString($params);

            $pem = $this->normalizePublicKeyToPem($publicKey);
            $publicKeyResource = @openssl_pkey_get_public($pem);
            if ($publicKeyResource === false) {
                Log::warning('PalmPay verifyWebhook: OpenSSL could not parse PALMPAY_PLATFORM_PUBLIC_KEY');
                return false;
            }

            $decoded = base64_decode($normalizedSignature, true);
            if ($decoded === false) {
                return false;
            }

            $result = @openssl_verify($md5Str, $decoded, $publicKeyResource, OPENSSL_ALGO_SHA1);
            return $result === 1;
        } catch (\Throwable $th) {
            Log::warning('PalmPay verifyWebhook exception: ' . $th->getMessage());
            return false;
        }
    }

    private function signBody(array $params): string
    {
        $privateKey = (string) env('PALMPAY_MERCHANT_PRIVATE_KEY_BASE64', '');
        if ($privateKey === '') {
            throw new \Exception('PalmPay merchant private key not configured');
        }

        $md5Str = $this->md5DigestString($params);

        $privateKeyResource = openssl_pkey_get_private($this->normalizePrivateKeyToPem($privateKey));
        if ($privateKeyResource === false) {
            throw new \Exception('Invalid PalmPay merchant private key');
        }

        $signature = '';
        $ok = openssl_sign($md5Str, $signature, $privateKeyResource, OPENSSL_ALGO_SHA1);
        if (!$ok) {
            throw new \Exception('Failed to sign PalmPay request');
        }

        return base64_encode($signature);
    }

    private function logRequestOrigin(string $action, string $url): void
    {
        try {
            $publicIp = null;

            $ipifyResponse = Http::timeout(10)->acceptJson()->get('https://api.ipify.org', [
                'format' => 'json',
            ]);

            if ($ipifyResponse->successful()) {
                $publicIp = $ipifyResponse->json('ip');
            }

            Log::info('PalmPay outbound request debug', [
                'action' => $action,
                'url' => $url,
                'public_ip' => $publicIp,
                'app_url' => config('app.url'),
                'host' => gethostname(),
            ]);
        } catch (\Throwable $th) {
            Log::warning('PalmPay outbound request debug failed', [
                'action' => $action,
                'url' => $url,
                'message' => $th->getMessage(),
                'host' => gethostname(),
            ]);
        }
    }

    private function normalizePrivateKeyToPem(string $key): string
    {
        $trimmed = trim($key);
        if (str_contains($trimmed, 'BEGIN')) {
            return $trimmed;
        }

        $body = preg_replace('/\s+/', '', $trimmed);
        $mod = strlen($body) % 4;
        if ($mod !== 0) {
            $body .= str_repeat('=', 4 - $mod);
        }

        return "-----BEGIN PRIVATE KEY-----\n" .
            wordwrap($body, 64, "\n", true) .
            "\n-----END PRIVATE KEY-----\n";
    }

    private function normalizePublicKeyToPem(string $key): string
    {
        $trimmed = trim($key);
        if (str_contains($trimmed, 'BEGIN')) {
            return $trimmed;
        }

        $body = preg_replace('/\s+/', '', $trimmed);
        $mod = strlen($body) % 4;
        if ($mod !== 0) {
            $body .= str_repeat('=', 4 - $mod);
        }

        $formatted = wordwrap($body, 64, "\n", true);

        $pem1 = "-----BEGIN PUBLIC KEY-----\n" . $formatted . "\n-----END PUBLIC KEY-----\n";
        if (@openssl_pkey_get_public($pem1) !== false) {
            return $pem1;
        }

        $pem2 = "-----BEGIN RSA PUBLIC KEY-----\n" . $formatted . "\n-----END RSA PUBLIC KEY-----\n";
        if (@openssl_pkey_get_public($pem2) !== false) {
            return $pem2;
        }

        return $pem1;
    }

    /**
     * Fetch the official live Nigerian bank list supported by PalmPay payouts.
     * Cached for 12 hours so every bank code (e.g. Moniepoint MFB, OPay, Kuda, GTBank) matches PalmPay exactly.
     */
    public function queryBankList(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('palmpay_bank_list_ng', 43200, function () {
            $baseUrl = rtrim((string) env('PALMPAY_BASE_URL', ''), '/');
            $appId = (string) env('PALMPAY_APP_ID', '');

            if ($baseUrl === '' || $appId === '') {
                return [];
            }

            try {
                $body = [
                    'requestTime' => (int) floor(microtime(true) * 1000),
                    'version' => 'V1.1',
                    'nonceStr' => Str::random(32),
                    'businessType' => 0,
                ];

                $signature = $this->signBody($body);

                $res = Http::timeout(20)->withHeaders([
                    'Accept' => 'application/json, text/plain, */*',
                    'Content-Type' => 'application/json',
                    'CountryCode' => (string) env('PALMPAY_COUNTRY_CODE', 'NG'),
                    'Authorization' => 'Bearer ' . $appId,
                    'Signature' => $signature,
                ])->post($baseUrl . '/api/v2/general/merchant/queryBankList', $body);

                $json = $res->json();

                if ($res->successful() && in_array($json['respCode'] ?? null, ['00000000', '00'], true) && is_array($json['data'] ?? null)) {
                    return $json['data'];
                }

                Log::warning('PalmPay queryBankList returned non-success', ['response' => $json]);
            } catch (\Throwable $e) {
                Log::warning('PalmPay queryBankList exception: ' . $e->getMessage());
            }

            return [];
        });
    }

    /**
     * Resolve a Flutterwave/CBN/NIBSS bank code (and optional bank name) to the exact bankCode accepted by PalmPay.
     */
    public function resolvePalmPayBankCode(string $code, ?string $bankName = null): string
    {
        $clean = trim($code);
        $mappedStatic = self::mapToPalmPayBankCode($clean);

        $liveBanks = $this->queryBankList();
        if (!empty($liveBanks)) {
            // 1. Exact code match against PalmPay's live list (try raw code, then static-mapped code)
            foreach (array_unique([$clean, $mappedStatic]) as $candidate) {
                foreach ($liveBanks as $bank) {
                    $liveCode = trim((string) ($bank['bankCode'] ?? ''));
                    if ($liveCode !== '' && strcasecmp($liveCode, $candidate) === 0) {
                        return $liveCode;
                    }
                }
            }

            // 2. Match by bank name against PalmPay's live list (handles Moniepoint MFB, OPay, Kuda, etc.)
            if ($bankName !== null && trim($bankName) !== '') {
                $normalize = static function (string $name): string {
                    $n = strtolower(trim($name));
                    $n = str_replace(['microfinance bank', 'microfinance', 'mfb', 'nigeria', 'limited', 'ltd', 'plc', 'bank', '(', ')', '-', '.', '&'], ' ', $n);
                    return trim(preg_replace('/\s+/', ' ', $n));
                };

                $targetFull = strtolower(trim($bankName));
                $targetNorm = $normalize($bankName);

                // Exact case-insensitive name match first
                foreach ($liveBanks as $bank) {
                    $liveName = strtolower(trim((string) ($bank['bankName'] ?? '')));
                    $liveCode = trim((string) ($bank['bankCode'] ?? ''));
                    if ($liveCode !== '' && $liveName === $targetFull) {
                        return $liveCode;
                    }
                }

                // Normalized name match + common Nigerian bank aliases (e.g. Nomba/Amucha, Paga/Pagatech, Safe Haven, OPay/Paycom, GTBank, UBA)
                $aliases = [
                    'nomba' => ['nomba', 'amucha'],
                    'amucha' => ['nomba', 'amucha'],
                    'paga' => ['paga', 'pagatech'],
                    'safe haven' => ['safe haven', 'safehaven'],
                    'safehaven' => ['safe haven', 'safehaven'],
                    'opay' => ['opay', 'paycom'],
                    'paycom' => ['opay', 'paycom'],
                    'moniepoint' => ['moniepoint', 'teamapt'],
                    'carbon' => ['carbon', 'one finance'],
                    'gtbank' => ['gtbank', 'guaranty trust'],
                    'guaranty trust' => ['gtbank', 'guaranty trust'],
                    'uba' => ['uba', 'united bank for africa'],
                    'fcmb' => ['fcmb', 'first city monument'],
                    'first bank' => ['first bank', 'fbn'],
                    'stanbic' => ['stanbic', 'stanbic ibtc'],
                    '9psb' => ['9psb', '9payment'],
                    'momo' => ['momo', 'mtn momo'],
                    'mintyn' => ['mintyn', 'mint finex'],
                ];

                $searchTerms = [$targetNorm];
                foreach ($aliases as $key => $variants) {
                    if (str_contains($targetNorm, $key)) {
                        $searchTerms = array_merge($searchTerms, $variants);
                    }
                }
                $searchTerms = array_values(array_unique(array_filter($searchTerms)));

                if (!empty($searchTerms)) {
                    foreach ($liveBanks as $bank) {
                        $liveName = (string) ($bank['bankName'] ?? '');
                        $liveCode = trim((string) ($bank['bankCode'] ?? ''));
                        if ($liveCode === '' || $liveName === '') {
                            continue;
                        }
                        $liveNorm = $normalize($liveName);
                        if ($liveNorm === '') {
                            continue;
                        }
                        foreach ($searchTerms as $term) {
                            if ($liveNorm === $term || str_contains($liveNorm, $term) || str_contains($term, $liveNorm)) {
                                Log::info('PalmPay bank code resolved by name', [
                                    'input_code' => $clean,
                                    'input_name' => $bankName,
                                    'resolved_code' => $liveCode,
                                    'resolved_name' => $liveName,
                                ]);
                                return $liveCode;
                            }
                        }
                    }
                }
            }
        }

        return $mappedStatic;
    }

    public static function mapToPalmPayBankCode(string $code): string
    {
        $clean = trim($code);
        $clean3 = str_pad(ltrim($clean, '0'), 3, '0', STR_PAD_LEFT);

        // Standard NIBSS 6-digit bank codes used by PalmPay Nigeria (maps CBN/Flutterwave 3-5 digit codes too)
        $map = [
            // Commercial & Non-Interest Banks
            '044' => '000014', // Access Bank
            '063' => '000005', // Access Bank (Diamond)
            '023' => '000009', // Citibank Nigeria
            '050' => '000010', // Ecobank Nigeria
            '070' => '000007', // Fidelity Bank
            '011' => '000016', // First Bank of Nigeria
            '214' => '000003', // First City Monument Bank (FCMB)
            '103' => '000027', // Globus Bank
            '00103' => '000027', // Globus Bank
            '058' => '000013', // Guaranty Trust Bank (GTBank)
            '030' => '000020', // Heritage Bank
            '301' => '000006', // Jaiz Bank
            '082' => '000002', // Keystone Bank
            '303' => '000029', // Lotus Bank
            '107' => '000036', // Optimus Bank
            '104' => '000030', // Parallex Bank
            '076' => '000008', // Polaris Bank
            '105' => '000031', // PremiumTrust Bank
            '101' => '000023', // Providus Bank
            '106' => '000034', // Signature Bank
            '221' => '000012', // Stanbic IBTC Bank
            '068' => '000021', // Standard Chartered Bank
            '232' => '000001', // Sterling Bank
            '100' => '000022', // SunTrust Bank
            '302' => '000026', // TAJ Bank
            '102' => '000025', // Titan Trust Bank
            '032' => '000018', // Union Bank of Nigeria
            '033' => '000004', // United Bank for Africa (UBA)
            '215' => '000011', // Unity Bank
            '035' => '000017', // Wema Bank
            '057' => '000015', // Zenith Bank

            // Popular MFBs, Wallets & PSBs
            '120001' => '120001', // 9PSB
            '120002' => '120002', // HopePSB
            '120003' => '120003', // MoMo PSB
            '120004' => '120004', // SmartCash PSB
            '120005' => '120005', // MoneyMaster PSB
            '090134' => '090134', // Accion MFB
            '565' => '100026',    // Carbon / One Finance (Flutterwave code)
            '100026' => '100026', // Carbon / One Finance
            '090470' => '090470', // Dot MFB
            '50126' => '090328',  // Eyowo (Flutterwave code)
            '090328' => '090328', // Eyowo
            '51318' => '090551',  // FairMoney MFB (Flutterwave code)
            '090551' => '090551', // FairMoney MFB
            '100022' => '100022', // GoMoney
            '50211' => '090267',  // Kuda MFB (Flutterwave code)
            '090267' => '090267', // Kuda MFB
            '090177' => '090177', // LAPO MFB
            '50304' => '090281',  // Mint Finex MFB / Mintyn (Flutterwave code)
            '090281' => '090281', // Mint Finex MFB / Mintyn
            '50515' => '090405',  // Moniepoint MFB (Flutterwave code)
            '090405' => '090405', // Moniepoint MFB
            '51229' => '090645',  // Nomba / Amucha MFB (Flutterwave code)
            '090645' => '090645', // Nomba / Amucha MFB
            '999032' => '100004', // OPay
            '999992' => '100004', // OPay
            '100004' => '100004', // OPay
            '327' => '100002',    // Paga (Flutterwave/CBN code)
            '100002' => '100002', // Paga
            '999991' => '100033', // PalmPay
            '100033' => '100033', // PalmPay
            '100039' => '100039', // Paystack-Titan
            '51283' => '090497',  // Raven Bank (Flutterwave code)
            '090497' => '090497', // Raven Bank
            '090198' => '090198', // Renmoney MFB
            '125' => '090175',    // Rubies MFB (Flutterwave code)
            '090175' => '090175', // Rubies MFB
            '51113' => '090286',  // Safe Haven MFB (Flutterwave code)
            '090286' => '090286', // Safe Haven MFB
            '51310' => '090325',  // Sparkle MFB (Flutterwave code)
            '090325' => '090325', // Sparkle MFB
            '566' => '090110',    // VFD MFB (Flutterwave code)
            '090110' => '090110', // VFD MFB
        ];

        if (isset($map[$clean])) {
            return $map[$clean];
        }

        if (strlen($clean) <= 3 && isset($map[$clean3])) {
            return $map[$clean3];
        }

        return $clean;
    }
}
