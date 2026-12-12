<?php

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/src/helpers.php';

$envFile = BASE_PATH . '/.env';
$hasEnvFile = is_file($envFile) && is_readable($envFile);
if ($hasEnvFile) {
    load_env($envFile);
}

$allPassed = true;
$printResult = static function (string $label, bool $ok, string $detail = '') use (&$allPassed): void {
    if (!$ok) {
        $allPassed = false;
    }
    $tag = $ok ? '[PASS]' : '[FAIL]';
    $suffix = $detail !== '' ? " ({$detail})" : '';
    echo "{$tag} {$label}{$suffix}" . PHP_EOL;
};

// 1. PHP version >= 8.1
$printResult('PHP version >= 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION);

// 2. Required extensions
foreach (['curl', 'pdo_sqlite', 'mbstring', 'json'] as $ext) {
    $printResult("PHP extension: {$ext}", extension_loaded($ext));
}

// 3. storage/ writable
$storageWritable = is_dir(STORAGE_PATH) && is_writable(STORAGE_PATH);
$printResult('storage/ directory writable', $storageWritable, STORAGE_PATH);

// 4. .env present and required keys non-empty
$printResult('.env file present and readable', $hasEnvFile, $envFile);

$requiredKeys = [
    'BKASH_ENV',
    'BKASH_APP_KEY',
    'BKASH_APP_SECRET',
    'BKASH_USERNAME',
    'BKASH_PASSWORD',
    'APP_URL',
    'STORE_NAME',
];

$missingKeys = [];
foreach ($requiredKeys as $key) {
    if (trim((string) env($key, '')) === '') {
        $missingKeys[] = $key;
    }
}
$printResult(
    'Required .env keys non-empty',
    $missingKeys === [],
    $missingKeys === [] ? 'all present' : 'missing: ' . implode(', ', $missingKeys)
);

// 5. Outbound HTTPS to bKash base URL host
$envMode = strtolower((string) env('BKASH_ENV', 'sandbox'));
$bkashHostUrl = $envMode === 'production'
    ? 'https://tokenized.pay.bka.sh/v1.2.0-beta/tokenized/checkout'
    : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

$reachable = false;
$reachDetail = $bkashHostUrl;

if (function_exists('curl_init')) {
    $ch = curl_init($bkashHostUrl);
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $ok = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($ok !== false && $httpCode > 0) {
            $reachable = true;
            $reachDetail = "{$bkashHostUrl} -> HTTP {$httpCode}";
        } else {
            $reachDetail = "{$bkashHostUrl} -> {$err}";
        }
    }
}
$printResult('Outbound HTTPS to bKash host', $reachable, $reachDetail);

echo PHP_EOL . ($allPassed ? 'All checks passed.' : 'One or more checks failed.') . PHP_EOL;
exit($allPassed ? 0 : 1);
