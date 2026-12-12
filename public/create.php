<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Db.php';
require_once BASE_PATH . '/src/Csrf.php';
require_once BASE_PATH . '/src/RateLimit.php';
require_once BASE_PATH . '/src/Bkash.php';

enforce_https();
send_security_headers();
start_secure_session();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed');
}

if (!Csrf::verify(isset($_POST['_csrf']) && is_string($_POST['_csrf']) ? $_POST['_csrf'] : null)) {
    set_flash('error', 'Security token expired. Please try again.');
    header('Location: index.php');
    exit;
}

$turnstileToken = isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response'])
    ? $_POST['cf-turnstile-response']
    : null;
if (!verify_turnstile($turnstileToken, client_ip())) {
    set_flash('error', 'Please complete the security check and try again.');
    header('Location: index.php');
    exit;
}

$minAmount = (float) env('MIN_AMOUNT', 10);
$maxAmount = (float) env('MAX_AMOUNT', 50000);

$rawAmount = $_POST['amount'] ?? '';
if (!is_string($rawAmount) || !is_numeric($rawAmount)) {
    set_flash('error', 'Please enter a valid numeric amount.');
    header('Location: index.php');
    exit;
}

$amountFloat = round((float) $rawAmount, 2);
if ($amountFloat < $minAmount || $amountFloat > $maxAmount) {
    set_flash('error', sprintf('Amount must be between %.2f and %.2f BDT.', $minAmount, $maxAmount));
    header('Location: index.php');
    exit;
}
$amountStr = number_format($amountFloat, 2, '.', '');

$reference = isset($_POST['ref']) && is_string($_POST['ref'])
    ? mb_substr(trim($_POST['ref']), 0, 64, 'UTF-8')
    : '';

$signSecret = (string) env('SIGN_SECRET', '');
$sig = isset($_POST['sig']) && is_string($_POST['sig']) ? trim($_POST['sig']) : '';
if ($signSecret !== '' && $sig !== '') {
    $expectedSig = hash_hmac('sha256', $amountStr . '|' . $reference, $signSecret);
    if (!hash_equals($expectedSig, $sig)) {
        set_flash('error', 'Invalid payment link signature.');
        header('Location: index.php');
        exit;
    }
}

$ip = client_ip();
if (!RateLimit::check($ip, 'create_payment', 10, 600)) {
    app_log('warning', 'Rate limit exceeded', ['ip' => $ip]);
    set_flash('error', 'Too many payment attempts. Please wait a few minutes and try again.');
    header('Location: index.php');
    exit;
}

$appUrl = rtrim((string) env('APP_URL', ''), '/');
if ($appUrl === '') {
    $appUrl = (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

$invoiceId = 'INV' . strtoupper(bin2hex(random_bytes(6)));
$receiptToken = bin2hex(random_bytes(32));
$now = gmdate('Y-m-d\TH:i:s\Z');

$pdo = Db::pdo();
$stmt = $pdo->prepare(
    'INSERT INTO payments (invoice_id, receipt_token, amount, reference, phone, status, created_at, updated_at, ip)
     VALUES (:invoice_id, :receipt_token, :amount, :reference, :phone, :status, :created_at, :updated_at, :ip)'
);
$stmt->execute([
    ':invoice_id'    => $invoiceId,
    ':receipt_token' => $receiptToken,
    ':amount'        => $amountStr,
    ':reference'     => $reference,
    ':phone'         => '',
    ':status'        => 'initiated',
    ':created_at'    => $now,
    ':updated_at'    => $now,
    ':ip'            => $ip,
]);

try {
    $bkash = new Bkash();
    $callbackUrl = $appUrl . '/callback.php?inv=' . urlencode($invoiceId);
    $sanitizedRef = substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $reference), 0, 30);
    $payerRef = $sanitizedRef !== '' ? $sanitizedRef : $invoiceId;

    $res = $bkash->create($amountStr, $invoiceId, $payerRef, $callbackUrl);

    $bkashUrl = (string) $res['bkashURL'];
    $parts = parse_url($bkashUrl);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    $validHost = $host === 'bka.sh'
        || str_ends_with($host, '.bka.sh')
        || $host === 'bkash.com'
        || str_ends_with($host, '.bkash.com');
    if ($scheme !== 'https' || !$validHost) {
        throw new RuntimeException('Untrusted bKash redirect URL host: ' . $host);
    }

    $upd = $pdo->prepare(
        'UPDATE payments SET payment_id = :payment_id, updated_at = :updated_at WHERE invoice_id = :invoice_id'
    );
    $upd->execute([
        ':payment_id' => (string) $res['paymentID'],
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':invoice_id' => $invoiceId,
    ]);

    app_log('info', 'Payment initiated', [
        'invoice_id' => $invoiceId,
        'payment_id' => (string) $res['paymentID'],
        'amount'     => $amountStr,
    ]);

    header('Location: ' . (string) $res['bkashURL']);
    exit;
} catch (Throwable $e) {
    $upd = $pdo->prepare(
        'UPDATE payments SET status = :status, updated_at = :updated_at WHERE invoice_id = :invoice_id'
    );
    $upd->execute([
        ':status'     => 'failed',
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':invoice_id' => $invoiceId,
    ]);

    app_log('error', 'Payment creation failed', [
        'invoice_id' => $invoiceId,
        'error'      => $e->getMessage(),
    ]);

    set_flash('error', 'Unable to start bKash payment right now. Please try again.');
    header('Location: index.php');
    exit;
}
