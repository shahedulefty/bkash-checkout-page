<?php

declare(strict_types=1);

final class Bkash
{
    private const TOKEN_BUFFER_SECONDS = 300; // Refresh ~5 min before 1h expiry.

    private string $baseUrl;
    private string $appKey;
    private string $appSecret;
    private string $username;
    private string $password;
    private string $tokenFile;

    public function __construct()
    {
        $envMode = strtolower((string) env('BKASH_ENV', 'sandbox'));
        $this->baseUrl = $envMode === 'production'
            ? 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout'
            : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

        $this->appKey = (string) env('BKASH_APP_KEY', '');
        $this->appSecret = (string) env('BKASH_APP_SECRET', '');
        $this->username = (string) env('BKASH_USERNAME', '');
        $this->password = (string) env('BKASH_PASSWORD', '');
        $this->tokenFile = STORAGE_PATH . '/token.json';
    }

    public function isConfigured(): bool
    {
        return $this->appKey !== ''
            && $this->appSecret !== ''
            && $this->username !== ''
            && $this->password !== '';
    }

    /**
     * Strict bKash success check.
     */
    public static function isPaymentSuccessful(array $res): bool
    {
        return ($res['statusCode'] ?? '') === '0000'
            && ($res['statusMessage'] ?? '') === 'Successful'
            && ($res['transactionStatus'] ?? '') === 'Completed';
    }

    /**
     * Return a valid id_token, using storage/token.json cache and /token/refresh when near expiry.
     */
    public function getToken(bool $forceRefresh = false): string
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('bKash credentials are not configured.');
        }

        if (!$forceRefresh) {
            $cached = $this->readTokenFile();
            if ($cached !== null && !empty($cached['id_token']) && (int) ($cached['expires_at'] ?? 0) > (time() + self::TOKEN_BUFFER_SECONDS)) {
                return (string) $cached['id_token'];
            }
        }

        $fp = fopen($this->tokenFile, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Cannot open token cache file.');
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Cannot lock token cache file.');
            }

            rewind($fp);
            $raw = stream_get_contents($fp);
            $cached = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            if (!is_array($cached)) {
                $cached = [];
            }

            if (!$forceRefresh && !empty($cached['id_token']) && (int) ($cached['expires_at'] ?? 0) > (time() + self::TOKEN_BUFFER_SECONDS)) {
                return (string) $cached['id_token'];
            }

            // Try /token/refresh first if we have a refresh_token.
            $response = null;
            if (!empty($cached['refresh_token'])) {
                try {
                    $refreshRes = $this->request(
                        '/token/refresh',
                        [
                            'app_key'       => $this->appKey,
                            'app_secret'    => $this->appSecret,
                            'refresh_token' => (string) $cached['refresh_token'],
                        ],
                        [
                            'username: ' . $this->username,
                            'password: ' . $this->password,
                        ]
                    );
                    if (!empty($refreshRes['id_token'])) {
                        $response = $refreshRes;
                    }
                } catch (Throwable $e) {
                    app_log('warning', 'bKash token refresh failed, falling back to grant', ['error' => $e->getMessage()]);
                }
            }

            // Fall back to /token/grant.
            if ($response === null) {
                $response = $this->request(
                    '/token/grant',
                    [
                        'app_key'    => $this->appKey,
                        'app_secret' => $this->appSecret,
                    ],
                    [
                        'username: ' . $this->username,
                        'password: ' . $this->password,
                    ]
                );
            }

            if (empty($response['id_token'])) {
                throw new RuntimeException((string) ($response['statusMessage'] ?? 'Failed to obtain bKash token.'));
            }

            $expiresIn = (int) ($response['expires_in'] ?? 3600);
            $payload = [
                'id_token'      => (string) $response['id_token'],
                'refresh_token' => (string) ($response['refresh_token'] ?? ($cached['refresh_token'] ?? '')),
                'expires_at'    => time() + $expiresIn,
                'updated_at'    => gmdate('Y-m-d\TH:i:s\Z'),
            ];

            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            fflush($fp);
            @chmod($this->tokenFile, 0600);

            return $payload['id_token'];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    /**
     * Create a bKash tokenized checkout payment.
     */
    public function create(string $amount, string $invoiceId, string $payerReference, string $callbackUrl): array
    {
        $body = [
            'mode'                  => '0011',
            'payerReference'        => $payerReference,
            'callbackURL'           => $callbackUrl,
            'amount'                => $amount,
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $invoiceId,
        ];

        $res = $this->authorizedPost('/create', $body);
        if (empty($res['paymentID']) || empty($res['bkashURL'])) {
            throw new RuntimeException((string) ($res['statusMessage'] ?? 'bKash create payment failed.'));
        }
        return $res;
    }

    /**
     * Execute an authorized bKash payment.
     */
    public function execute(string $paymentId): array
    {
        return $this->authorizedPost('/execute', ['paymentID' => $paymentId]);
    }

    /**
     * Query authoritative payment status.
     */
    public function status(string $paymentId): array
    {
        return $this->authorizedPost('/payment/status', ['paymentID' => $paymentId]);
    }

    private function authorizedPost(string $endpoint, array $body): array
    {
        $token = $this->getToken();
        $httpCode = 0;
        $res = $this->request($endpoint, $body, [
            'Authorization: ' . $token,
            'X-APP-Key: ' . $this->appKey,
        ], $httpCode);

        // Retry at most once with a fresh token only on explicit token errors or HTTP 401.
        $msg = strtolower((string) ($res['message'] ?? ''));
        $isTokenError = $httpCode === 401
            || str_contains($msg, 'expired')
            || str_contains($msg, 'unauthorized')
            || str_contains($msg, 'invalid token');

        if ($isTokenError) {
            $token = $this->getToken(true);
            $res = $this->request($endpoint, $body, [
                'Authorization: ' . $token,
                'X-APP-Key: ' . $this->appKey,
            ], $httpCode);
        }

        return $res;
    }

    private function request(string $endpoint, array $body, array $extraHeaders = [], int &$httpCode = 0): array
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL.');
        }

        $headers = array_merge([
            'Content-Type: application/json',
            'Accept: application/json',
        ], $extraHeaders);

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_SLASHES),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            app_log('error', 'bKash cURL error', ['endpoint' => $endpoint, 'error' => $err]);
            throw new RuntimeException('Network error communicating with bKash.');
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            app_log('error', 'bKash non-JSON response', ['endpoint' => $endpoint, 'http_code' => $httpCode]);
            throw new RuntimeException('Invalid response from bKash.');
        }

        return $decoded;
    }

    private function readTokenFile(): ?array
    {
        if (!is_file($this->tokenFile)) {
            return null;
        }
        $raw = @file_get_contents($this->tokenFile);
        if ($raw === false || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }
}
