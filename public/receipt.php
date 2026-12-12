<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Db.php';

enforce_https();
$nonce = bin2hex(random_bytes(16));
send_security_headers($nonce);

$token = trim((string) ($_GET['t'] ?? ''));
$row = false;

if (preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
    $pdo = Db::pdo();
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE receipt_token = :token LIMIT 1');
    $stmt->execute([':token' => $token]);
    $fetched = $stmt->fetch();
    if ($fetched !== false && hash_equals((string) $fetched['receipt_token'], $token)) {
        $row = $fetched;
    }
}

$storeName = (string) env('STORE_NAME', 'My Store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Receipt – <?= esc($storeName) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main class="container">
        <section class="card">
            <?php if ($row === false): ?>
                <header class="card-header">
                    <div class="brand-badge">bKash</div>
                    <h1>Receipt Not Found</h1>
                    <p class="subtitle">This receipt link is invalid or unavailable.</p>
                </header>
                <div class="actions">
                    <a href="index.php" class="btn btn-primary">Back to Payment Form</a>
                </div>
            <?php else: ?>
                <?php
                $status = (string) $row['status'];
                $badgeClass = match ($status) {
                    'completed' => 'status-completed',
                    'cancelled' => 'status-cancelled',
                    'failed'    => 'status-failed',
                    default     => 'status-pending',
                };
                $displayPhone = mask_phone((string) ($row['customer_msisdn'] ?: $row['phone']));
                ?>
                <header class="card-header">
                    <div class="brand-badge">bKash</div>
                    <h1><?= esc($storeName) ?></h1>
                    <p class="subtitle">Payment Receipt / পেমেন্ট রসিদ</p>
                    <span class="status-badge <?= esc($badgeClass) ?>"><?= esc(ucfirst($status)) ?></span>
                </header>

                <dl class="receipt-details">
                    <div class="receipt-row">
                        <dt>Amount</dt>
                        <dd class="amount-value"><?= esc((string) $row['amount']) ?> BDT</dd>
                    </div>
                    <?php if (!empty($row['trx_id'])): ?>
                        <div class="receipt-row">
                            <dt>TrxID</dt>
                            <dd><code><?= esc((string) $row['trx_id']) ?></code></dd>
                        </div>
                    <?php endif; ?>
                    <div class="receipt-row">
                        <dt>Invoice</dt>
                        <dd><code><?= esc((string) $row['invoice_id']) ?></code></dd>
                    </div>
                    <?php if ($row['reference'] !== ''): ?>
                        <div class="receipt-row">
                            <dt>Reference</dt>
                            <dd><?= esc((string) $row['reference']) ?></dd>
                        </div>
                    <?php endif; ?>
                    <div class="receipt-row">
                        <dt>Account / Phone</dt>
                        <dd><?= esc($displayPhone) ?></dd>
                    </div>
                    <div class="receipt-row">
                        <dt>Time (UTC)</dt>
                        <dd><?= esc((string) $row['updated_at']) ?></dd>
                    </div>
                </dl>

                <div class="actions no-print">
                    <button type="button" id="print-btn" class="btn btn-secondary">Print Receipt</button>
                    <a href="index.php" class="btn btn-primary">New Payment</a>
                </div>
                <script nonce="<?= esc($nonce) ?>">
                    document.getElementById('print-btn')?.addEventListener('click', function () {
                        window.print();
                    });
                </script>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
