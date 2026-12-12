<?php

declare(strict_types=1);

// Never expose PHP errors to users; log them to storage/logs/app.log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

define('BASE_PATH', dirname(__DIR__));
define('STORAGE_PATH', BASE_PATH . '/storage');
define('LOGS_PATH', STORAGE_PATH . '/logs');
define('APP_LOG_FILE', LOGS_PATH . '/app.log');

ini_set('error_log', APP_LOG_FILE);

/**
 * Load key=value pairs from .env into $_ENV and $_SERVER without overwriting existing env vars.
 */
function load_env(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));
        if ($key === '') {
            continue;
        }

        $len = strlen($val);
        if ($len >= 2 && (($val[0] === '"' && $val[$len - 1] === '"') || ($val[0] === "'" && $val[$len - 1] === "'"))) {
            $val = substr($val, 1, -1);
        }

        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
        }
        if (!array_key_exists($key, $_SERVER)) {
            $_SERVER[$key] = $val;
        }
    }
}

/**
 * Read an environment variable with fallback.
 */
function env(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $_ENV)) {
        return $_ENV[$key];
    }
    if (array_key_exists($key, $_SERVER)) {
        return $_SERVER[$key];
    }
    $val = getenv($key);
    return $val !== false ? $val : $default;
}

/**
 * Escape HTML output safely (UTF-8).
 */
function esc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Write a structured log entry to storage/logs/app.log (never log secrets).
 */
function app_log(string $level, string $message, array $context = []): void
{
    if (!is_dir(LOGS_PATH)) {
        @mkdir(LOGS_PATH, 0750, true);
    }

    // Strip any accidental secret keys from context.
    $redactKeys = ['app_key', 'app_secret', 'password', 'id_token', 'refresh_token', 'authorization'];
    $safeContext = [];
    foreach ($context as $k => $v) {
        if (in_array(strtolower((string) $k), $redactKeys, true)) {
            $safeContext[$k] = '[REDACTED]';
        } else {
            $safeContext[$k] = $v;
        }
    }

    $entry = [
        'ts'    => gmdate('Y-m-d\TH:i:s\Z'),
        'level' => strtoupper($level),
        'msg'   => $message,
    ];
    if ($safeContext !== []) {
        $entry['ctx'] = $safeContext;
    }

    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    @file_put_contents(APP_LOG_FILE, $line, FILE_APPEND | LOCK_EX);
}

/**
 * Detect whether the current request is over HTTPS (including reverse proxy header).
 */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/**
 * Enforce HTTPS when APP_URL uses https:// (skipped on localhost for local testing).
 */
function enforce_https(): void
{
    $appUrl = (string) env('APP_URL', '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $isLocal = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');

    if (str_starts_with($appUrl, 'https://') && !$isLocal && !is_https()) {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        header('Location: https://' . $host . $uri, true, 301);
        exit;
    }
}

/**
 * Send standard security headers. Optionally pass a CSP script nonce.
 */
function send_security_headers(?string $scriptNonce = null): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    $scriptSrc = ($scriptNonce !== null ? "'self' 'nonce-" . $scriptNonce . "'" : "'self'")
        . ' https://challenges.cloudflare.com';
    header(
        "Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src {$scriptSrc}; "
        . "frame-src https://challenges.cloudflare.com; connect-src 'self' https://challenges.cloudflare.com; "
        . "form-action 'self' https://*.bka.sh; frame-ancestors 'none'; base-uri 'self'"
    );

    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/**
 * Start a hardened PHP session.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Return the client IP address.
 */
function client_ip(): string
{
    if (strtolower((string) env('TRUST_CLOUDFLARE', '')) === 'true') {
        $cfIp = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if (is_string($cfIp) && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
            return $cfIp;
        }
    }

    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * Store or retrieve a one-time flash message in session.
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    start_secure_session();
    if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

/**
 * Normalize an optional phone number (keeps digits/leading +; validates 11-digit BD mobile if BD format).
 */
function sanitize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
    if (str_starts_with($digits, '880') && strlen($digits) === 13) {
        $digits = '0' . substr($digits, 3);
    } elseif (str_starts_with($digits, '1') && strlen($digits) === 10) {
        $digits = '0' . $digits;
    }
    return substr($digits, 0, 15);
}

/**
 * Mask a phone number for receipt display (e.g. 017****5678).
 */
function mask_phone(?string $phone): string
{
    $p = trim((string) $phone);
    if ($p === '') {
        return '—';
    }
    $len = strlen($p);
    if ($len <= 6) {
        return str_repeat('*', $len);
    }
    return substr($p, 0, 3) . str_repeat('*', $len - 7) . substr($p, -4);
}

/**
 * Verify bKash execute/status response against the stored payment row.
 */
function verify_payment_response(array $res, array $row): bool
{
    if (!Bkash::isPaymentSuccessful($res)) {
        return false;
    }

    $poisha = static fn($v): int => (int) round(((float) $v) * 100);
    if ($poisha($res['amount'] ?? 0) !== $poisha($row['amount'])) {
        return false;
    }

    $returnedInvoice = (string) ($res['merchantInvoiceNumber'] ?? $res['merchantInvoice'] ?? '');
    return $returnedInvoice !== '' && hash_equals((string) $row['invoice_id'], $returnedInvoice);
}

/**
 * Classify a bKash status/execute response into:
 * 'completed' | 'review' | 'pending' | 'cancelled' | 'failed'
 */
function classify_payment_outcome(array $res, array $row): string
{
    if (verify_payment_response($res, $row)) {
        return 'completed';
    }

    if (($res['statusCode'] ?? '') === '0000' && ($res['transactionStatus'] ?? '') === 'Completed') {
        return 'review';
    }

    $trxStatus = strtolower((string) ($res['transactionStatus'] ?? ''));
    $statusMsg = strtolower((string) ($res['statusMessage'] ?? ''));

    if ($trxStatus === 'cancelled' || str_contains($statusMsg, 'cancel')) {
        return 'cancelled';
    }

    if (
        in_array($trxStatus, ['failed', 'expired', 'declined'], true)
        || str_contains($statusMsg, 'fail')
        || str_contains($statusMsg, 'expired')
        || str_contains($statusMsg, 'declined')
    ) {
        return 'failed';
    }

    return 'pending';
}

/**
 * Verify a Cloudflare Turnstile response token.
 * Returns true if TURNSTILE_SECRET_KEY is empty (feature off).
 */
function verify_turnstile(?string $token, string $ip): bool
{
    $secret = trim((string) env('TURNSTILE_SECRET_KEY', ''));
    if ($secret === '') {
        return true;
    }

    if ($token === null || trim($token) === '') {
        app_log('warning', 'Turnstile verification failed', ['error-codes' => ['missing-input-response']]);
        return false;
    }

    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    if ($ch === false) {
        app_log('warning', 'Turnstile cURL init failed', ['error-codes' => ['curl-init-failed']]);
        return false;
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => $secret,
            'response' => trim($token),
            'remoteip' => $ip,
        ]),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        app_log('warning', 'Turnstile request error', ['error-codes' => ['network-error'], 'detail' => $err]);
        return false;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || ($data['success'] ?? false) !== true) {
        app_log('warning', 'Turnstile verification rejected', [
            'error-codes' => is_array($data) ? ($data['error-codes'] ?? ['unknown']) : ['invalid-json'],
        ]);
        return false;
    }

    $returnedHost = strtolower(trim((string) ($data['hostname'] ?? '')));
    if ($returnedHost !== '') {
        $expectedHost = strtolower((string) parse_url((string) env('APP_URL', ''), PHP_URL_HOST));
        if ($expectedHost !== '' && $returnedHost !== $expectedHost) {
            app_log('warning', 'Turnstile hostname mismatch', [
                'error-codes'   => ['hostname-mismatch'],
                'returned_host' => $returnedHost,
            ]);
            return false;
        }
    }

    return true;
}
