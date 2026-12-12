<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Db.php';
require_once BASE_PATH . '/src/Bkash.php';

enforce_https();
send_security_headers();
start_secure_session();

$inv = trim((string) ($_GET['inv'] ?? ''));
$paymentId = trim((string) ($_GET['paymentID'] ?? ''));
$cbStatus = strtolower(trim((string) ($_GET['status'] ?? '')));

if ($inv === '' || $paymentId === '') {
    set_flash('error', 'Invalid payment callback parameters.');
    header('Location: index.php');
    exit;
}

$pdo = Db::pdo();
$stmt = $pdo->prepare('SELECT * FROM payments WHERE invoice_id = :invoice_id LIMIT 1');
$stmt->execute([':invoice_id' => $inv]);
$row = $stmt->fetch();

if ($row === false || empty($row['payment_id']) || !hash_equals((string) $row['payment_id'], $paymentId)) {
    app_log('warning', 'Callback mismatch or unknown invoice', ['inv' => $inv, 'payment_id' => $paymentId]);
    set_flash('error', 'Payment verification failed: record mismatch.');
    header('Location: index.php');
    exit;
}

// Idempotent: if already completed, redirect straight to receipt without re-executing.
if ($row['status'] === 'completed') {
    header('Location: receipt.php?t=' . urlencode((string) $row['receipt_token']));
    exit;
}

if ($cbStatus !== 'success') {
    $newStatus = $cbStatus === 'cancel' ? 'cancelled' : 'failed';
    $upd = $pdo->prepare(
        "UPDATE payments SET status = :status, updated_at = :updated_at WHERE id = :id AND status = 'initiated'"
    );
    $upd->execute([
        ':status'     => $newStatus,
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'         => (int) $row['id'],
    ]);

    app_log('info', 'Callback non-success', ['invoice_id' => $inv, 'status' => $newStatus, 'updated' => $upd->rowCount()]);
    $msg = $newStatus === 'cancelled'
        ? 'Payment was cancelled. You can try again below.'
        : 'Payment failed. Please try again.';
    set_flash('error', $msg);
    header('Location: index.php');
    exit;
}

// Atomically claim the row so only one concurrent callback executes it.
$claim = $pdo->prepare(
    "UPDATE payments SET status = 'processing', updated_at = :now WHERE id = :id AND status IN ('initiated', 'failed', 'cancelled')"
);
$claim->execute([
    ':now' => gmdate('Y-m-d\TH:i:s\Z'),
    ':id'  => (int) $row['id'],
]);

if ($claim->rowCount() !== 1) {
    $recheck = $pdo->prepare('SELECT status, receipt_token FROM payments WHERE id = :id LIMIT 1');
    $recheck->execute([':id' => (int) $row['id']]);
    $latest = $recheck->fetch();
    if ($latest !== false && $latest['status'] === 'completed') {
        header('Location: receipt.php?t=' . urlencode((string) $latest['receipt_token']));
        exit;
    }
    set_flash('info', 'Your payment is being processed, please refresh in a few seconds');
    header('Location: index.php');
    exit;
}

$bkash = new Bkash();
$res = [];
$statusOk = false;

try {
    $execRes = $bkash->execute($paymentId);
    if (Bkash::isPaymentSuccessful($execRes)) {
        $res = $execRes;
        $statusOk = true;
    }
} catch (Throwable $e) {
    app_log('warning', 'Execute failed, checking payment/status', [
        'invoice_id' => $inv,
        'error'      => $e->getMessage(),
    ]);
}

if (!$statusOk) {
    try {
        $res = $bkash->status($paymentId);
        $statusOk = true;
    } catch (Throwable $e) {
        app_log('error', 'payment/status check failed', [
            'invoice_id' => $inv,
            'error'      => $e->getMessage(),
        ]);
    }
}

if (!$statusOk) {
    $reset = $pdo->prepare(
        "UPDATE payments SET status = 'initiated', updated_at = :updated_at WHERE id = :id AND status != 'completed'"
    );
    $reset->execute([
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'         => (int) $row['id'],
    ]);

    app_log('warning', 'Could not confirm payment via payment/status', ['invoice_id' => $inv]);
    set_flash('error', 'We could not confirm your payment. Please do not pay again. Contact us with invoice ' . $inv . '.');
    header('Location: index.php');
    exit;
}

$returnedAmount = (string) ($res['amount'] ?? '');
$returnedInvoice = (string) ($res['merchantInvoiceNumber'] ?? $res['merchantInvoice'] ?? '');
$outcome = classify_payment_outcome($res, $row);

if ($outcome === 'completed') {
    $upd = $pdo->prepare(
        "UPDATE payments
         SET status = :status, trx_id = :trx_id, customer_msisdn = :msisdn, updated_at = :updated_at
         WHERE id = :id AND status != 'completed'"
    );
    $upd->execute([
        ':status'     => 'completed',
        ':trx_id'     => (string) ($res['trxID'] ?? ''),
        ':msisdn'     => (string) ($res['customerMsisdn'] ?? ''),
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'         => (int) $row['id'],
    ]);

    if ($upd->rowCount() > 0) {
        app_log('info', 'Payment completed', [
            'invoice_id' => $inv,
            'trx_id'     => (string) ($res['trxID'] ?? ''),
            'amount'     => $returnedAmount,
        ]);
    }

    header('Location: receipt.php?t=' . urlencode((string) $row['receipt_token']));
    exit;
}

if ($outcome === 'review') {
    $upd = $pdo->prepare(
        "UPDATE payments SET status = 'review', updated_at = :updated_at WHERE id = :id AND status != 'completed'"
    );
    $upd->execute([
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'         => (int) $row['id'],
    ]);

    app_log('error', 'Payment completed at bKash but mismatched amount or invoice', [
        'expected_invoice' => $row['invoice_id'],
        'returned_invoice' => $returnedInvoice,
        'expected_amount'  => $row['amount'],
        'returned_amount'  => $returnedAmount,
        'trx_id'           => $res['trxID'] ?? null,
    ]);

    set_flash('error', 'Your payment needs manual review. Contact us with invoice ' . $inv . '.');
    header('Location: index.php');
    exit;
}

if ($outcome === 'pending') {
    $upd = $pdo->prepare(
        "UPDATE payments SET status = 'initiated', updated_at = :updated_at WHERE id = :id AND status != 'completed'"
    );
    $upd->execute([
        ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ':id'         => (int) $row['id'],
    ]);

    app_log('info', 'Payment in non-final state', [
        'invoice_id'  => $inv,
        'trx_status'  => $res['transactionStatus'] ?? null,
        'status_code' => $res['statusCode'] ?? null,
    ]);

    set_flash('info', 'Your payment is still being processed. Please wait a moment and check again.');
    header('Location: index.php');
    exit;
}

$upd = $pdo->prepare(
    "UPDATE payments SET status = :status, updated_at = :updated_at WHERE id = :id AND status != 'completed'"
);
$upd->execute([
    ':status'     => $outcome,
    ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ':id'         => (int) $row['id'],
]);

app_log('warning', 'Payment verification failed', [
    'invoice_id'  => $inv,
    'status'      => $outcome,
    'status_code' => $res['statusCode'] ?? null,
    'trx_status'  => $res['transactionStatus'] ?? null,
    'amount'      => $returnedAmount,
]);

set_flash('error', 'Payment could not be verified. If money was deducted, please contact support.');
header('Location: index.php');
exit;
