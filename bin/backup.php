<?php

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once dirname(__DIR__) . '/src/helpers.php';
load_env(BASE_PATH . '/.env');
require_once BASE_PATH . '/src/Db.php';

$backupDir = trim((string) env('BACKUP_DIR', ''));
if ($backupDir === '') {
    $backupDir = STORAGE_PATH . '/backups';
}

if (!is_dir($backupDir) && !@mkdir($backupDir, 0750, true)) {
    app_log('error', 'Backup directory creation failed', ['dir' => $backupDir]);
    fwrite(STDERR, "Failed to create backup directory: {$backupDir}\n");
    exit(1);
}

$target = rtrim($backupDir, '/') . '/app-' . gmdate('Y-m-d') . '.sqlite';
if (is_file($target)) {
    @unlink($target);
}

try {
    $pdo = Db::pdo();
    $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
    @chmod($target, 0640);
} catch (Throwable $e) {
    app_log('error', 'SQLite backup failed', ['error' => $e->getMessage()]);
    fwrite(STDERR, "Backup failed: {$e->getMessage()}\n");
    exit(1);
}

$cutoff = time() - (14 * 86400);
$deleted = 0;
foreach (glob(rtrim($backupDir, '/') . '/app-*.sqlite') ?: [] as $file) {
    if (is_file($file) && @filemtime($file) < $cutoff) {
        if (@unlink($file)) {
            $deleted++;
        }
    }
}

app_log('info', 'SQLite backup completed', [
    'file'        => basename($target),
    'deleted_old' => $deleted,
]);

echo "Backup written to {$target} (removed {$deleted} old backup(s))." . PHP_EOL;
