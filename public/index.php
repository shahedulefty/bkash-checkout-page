<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Csrf.php';

enforce_https();
send_security_headers();
start_secure_session();

$storeName = (string) env('STORE_NAME', 'Pay with bKash');
$minAmount = (float) env('MIN_AMOUNT', 10);
$maxAmount = (float) env('MAX_AMOUNT', 50000);

$flash = get_flash();

// Prefill from ?amount=&ref=&phone= (strictly sanitized).
$prefillAmount = '';
if (isset($_GET['amount']) && is_string($_GET['amount']) && is_numeric($_GET['amount'])) {
    $val = round((float) $_GET['amount'], 2);
    if ($val >= $minAmount && $val <= $maxAmount) {
        $prefillAmount = number_format($val, 2, '.', '');
    }
}

$prefillRef = '';
if (isset($_GET['ref']) && is_string($_GET['ref'])) {
    $prefillRef = mb_substr(trim($_GET['ref']), 0, 64, 'UTF-8');
}

$signSecret = (string) env('SIGN_SECRET', '');
$sig = isset($_GET['sig']) && is_string($_GET['sig']) ? trim($_GET['sig']) : '';
$isSigned = $signSecret !== ''
    && $sig !== ''
    && $prefillAmount !== ''
    && hash_equals(hash_hmac('sha256', $prefillAmount . '|' . $prefillRef, $signSecret), $sig);

$turnstileSiteKey = trim((string) env('TURNSTILE_SITE_KEY', ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="data:,">
    <title><?= esc($storeName) ?> – bKash Payment</title>
    <link rel="stylesheet" href="assets/style.css">
    <?php if ($turnstileSiteKey !== ''): ?>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
</head>
<body>
    <main class="container">
        <section class="card">
            <header class="card-header">
                <div class="brand-badge">bKash</div>
                <h1><?= esc($storeName) ?></h1>
                <p class="subtitle">Pay securely via bKash / বিকাশ পেমেন্ট</p>
            </header>

            <?php if ($flash !== null): ?>
                <?php
                $flashType = match ($flash['type'] ?? 'info') {
                    'error'   => 'error',
                    'success' => 'success',
                    default   => 'info',
                };
                ?>
                <div class="alert alert-<?= esc($flashType) ?>" role="alert">
                    <?= esc((string) $flash['message']) ?>
                </div>
            <?php endif; ?>

            <form action="create.php" method="post">
                <?= Csrf::field() ?>
                <?php if ($isSigned): ?>
                    <input type="hidden" name="sig" value="<?= esc($sig) ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="amount">Amount / পরিমাণ (BDT) *</label>
                    <input
                        type="number"
                        id="amount"
                        name="amount"
                        step="0.01"
                        min="<?= esc((string) $minAmount) ?>"
                        max="<?= esc((string) $maxAmount) ?>"
                        value="<?= esc($prefillAmount) ?>"
                        placeholder="e.g. 500"
                        inputmode="decimal"
                        <?= $isSigned ? 'readonly' : '' ?>
                        required
                    >
                    <small class="hint">
                        Min <?= esc(number_format($minAmount, 0)) ?> – Max <?= esc(number_format($maxAmount, 0)) ?> BDT
                    </small>
                </div>

                <div class="form-group">
                    <label for="ref">Reference / রেফারেন্স <span class="optional">(optional)</span></label>
                    <input
                        type="text"
                        id="ref"
                        name="ref"
                        maxlength="64"
                        value="<?= esc($prefillRef) ?>"
                        placeholder="Order ID, name, or note"
                    >
                </div>

                <?php if ($turnstileSiteKey !== ''): ?>
                    <div class="cf-turnstile" data-sitekey="<?= esc($turnstileSiteKey) ?>" data-theme="light"></div>
                <?php endif; ?>

                <button type="submit" class="btn btn-primary">Pay with bKash</button>
            </form>
        </section>
    </main>
</body>
</html>
