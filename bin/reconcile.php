<?php

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Db.php';
require_once BASE_PATH . '/src/Bkash.php';

$pdo = Db::pdo();
$bkash = new Bkash();

$now = time();
$upperBound = gmdate('Y-m-d\TH:i:s\Z', $now - 180);    // 3 minutes ago
$lowerBound = gmdate('Y-m-d\TH:i:s\Z', $now - 86400);  // 24 hours ago

// Log any stale processing rows older than 24 hours.
$staleStmt = $pdo->prepare(
    "SELECT invoice_id, payment_id, created_at FROM payments
     WHERE status = 'processing' AND created_at < :lower"
);
$staleStmt->execute([':lower' => $lowerBound]);
foreach ($staleStmt->fetchAll() as $stale) {
    app_log('error', 'Stale processing payment older than 24h', $stale);
}

$stmt = $pdo->prepare(
    "SELECT * FROM payments
     WHERE status IN ('initiated', 'processing', 'failed', 'cancelled')
       AND payment_id IS NOT NULL
       AND payment_id != ''
       AND created_at <= :upper
       AND created_at >= :lower
     ORDER BY created_at ASC"
);
$stmt->execute([
    ':upper' => $upperBound,
    ':lower' => $lowerBound,
]);
$rows = $stmt->fetchAll();

if ($rows === []) {
    exit(0);
}

foreach ($rows as $idx => $row) {
    if ($idx > 0) {
        sleep(1);
    }

    $inv = (string) $row['invoice_id'];
    $paymentId = (string) $row['payment_id'];

    try {
        $res = $bkash->status($paymentId);
    } catch (Throwable $e) {
        app_log('warning', 'Reconcile status query error', [
            'invoice_id' => $inv,
            'payment_id' => $paymentId,
            'error'      => $e->getMessage(),
        ]);
        continue;
    }

    $outcome = classify_payment_outcome($res, $row);
    $returnedAmount = (string) ($res['amount'] ?? '');
    $returnedInvoice = (string) ($res['merchantInvoiceNumber'] ?? $res['merchantInvoice'] ?? '');

    if ($outcome === 'completed') {
        $upd = $pdo->prepare(
            "UPDATE payments
             SET status = 'completed', trx_id = :trx_id, customer_msisdn = :msisdn, updated_at = :updated_at
             WHERE id = :id AND status != 'completed'"
        );
        $upd->execute([
            ':trx_id'     => (string) ($res['trxID'] ?? ''),
            ':msisdn'     => (string) ($res['customerMsisdn'] ?? ''),
            ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id'         => (int) $row['id'],
        ]);

        app_log('info', 'Reconcile marked completed', [
            'invoice_id' => $inv,
            'trx_id'     => (string) ($res['trxID'] ?? ''),
            'updated'    => $upd->rowCount(),
        ]);
        continue;
    }

    if ($outcome === 'review') {
        $upd = $pdo->prepare(
            "UPDATE payments SET status = 'review', updated_at = :updated_at WHERE id = :id AND status != 'completed'"
        );
        $upd->execute([
            ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id'         => (int) $row['id'],
        ]);

        app_log('error', 'Reconcile detected mismatch on completed payment', [
            'expected_invoice' => $row['invoice_id'],
            'returned_invoice' => $returnedInvoice,
            'expected_amount'  => $row['amount'],
            'returned_amount'  => $returnedAmount,
            'trx_id'           => $res['trxID'] ?? null,
        ]);
        continue;
    }

    if ($outcome === 'cancelled' || $outcome === 'failed') {
        $upd = $pdo->prepare(
            "UPDATE payments
             SET status = :status, updated_at = :updated_at
             WHERE id = :id AND status != 'completed'"
        );
        $upd->execute([
            ':status'     => $outcome,
            ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id'         => (int) $row['id'],
        ]);

        app_log('info', 'Reconcile marked terminal non-success', [
            'invoice_id' => $inv,
            'status'     => $outcome,
            'trx_status' => $res['transactionStatus'] ?? null,
        ]);
        continue;
    }

    app_log('info', 'Reconcile left non-final', [
        'invoice_id'  => $inv,
        'status_code' => $res['statusCode'] ?? null,
        'trx_status'  => $res['transactionStatus'] ?? null,
    ]);
}
