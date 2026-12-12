<?php

declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        if (!is_dir(STORAGE_PATH)) {
            mkdir(STORAGE_PATH, 0750, true);
        }

        $pdo = new PDO('sqlite:' . STORAGE_PATH . '/app.sqlite', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        self::migrate($pdo);
        self::$pdo = $pdo;

        return self::$pdo;
    }

    private static function migrate(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS payments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                invoice_id TEXT NOT NULL UNIQUE,
                receipt_token TEXT NOT NULL UNIQUE,
                amount TEXT NOT NULL,
                reference TEXT NOT NULL DEFAULT '',
                phone TEXT NOT NULL DEFAULT '',
                payment_id TEXT,
                trx_id TEXT,
                status TEXT NOT NULL DEFAULT 'initiated',
                customer_msisdn TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                ip TEXT NOT NULL
            );

            CREATE INDEX IF NOT EXISTS idx_payments_invoice_id ON payments(invoice_id);
            CREATE INDEX IF NOT EXISTS idx_payments_receipt_token ON payments(receipt_token);
            CREATE INDEX IF NOT EXISTS idx_payments_payment_id ON payments(payment_id);

            CREATE TABLE IF NOT EXISTS rate_limits (
                ip TEXT NOT NULL,
                action TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                window_start INTEGER NOT NULL,
                PRIMARY KEY (ip, action)
            );
        SQL);
    }
}
