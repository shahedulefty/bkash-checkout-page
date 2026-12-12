<?php

declare(strict_types=1);

final class RateLimit
{
    /**
     * Allow up to $maxAttempts per $windowSeconds for an IP + action.
     */
    public static function check(
        string $ip,
        string $action = 'create_payment',
        int $maxAttempts = 5,
        int $windowSeconds = 600
    ): bool {
        $pdo = Db::pdo();
        $now = time();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'SELECT attempts, window_start FROM rate_limits WHERE ip = :ip AND action = :action'
            );
            $stmt->execute([':ip' => $ip, ':action' => $action]);
            $row = $stmt->fetch();

            if ($row === false) {
                $ins = $pdo->prepare(
                    'INSERT INTO rate_limits (ip, action, attempts, window_start) VALUES (:ip, :action, 1, :ws)'
                );
                $ins->execute([':ip' => $ip, ':action' => $action, ':ws' => $now]);
                $pdo->commit();
                return true;
            }

            if (($now - (int) $row['window_start']) >= $windowSeconds) {
                $upd = $pdo->prepare(
                    'UPDATE rate_limits SET attempts = 1, window_start = :ws WHERE ip = :ip AND action = :action'
                );
                $upd->execute([':ws' => $now, ':ip' => $ip, ':action' => $action]);
                $pdo->commit();
                return true;
            }

            if ((int) $row['attempts'] >= $maxAttempts) {
                $pdo->commit();
                return false;
            }

            $upd = $pdo->prepare(
                'UPDATE rate_limits SET attempts = attempts + 1 WHERE ip = :ip AND action = :action'
            );
            $upd->execute([':ip' => $ip, ':action' => $action]);
            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            app_log('error', 'RateLimit DB error', ['error' => $e->getMessage()]);
            return true;
        }
    }
}
