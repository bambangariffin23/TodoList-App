<?php

declare(strict_types=1);

/**
 * Pengujian integrasi Telegram pada MariaDB 11 nyata (notification_logs, notification_deliveries,
 * user_settings, idempotensi, retry, dan sanitasi error).
 *
 * Cara jalan: php -d extension=pdo_mysql tests/e2e/TelegramMariaDbTest.php
 */

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

function assertTg(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException('Telegram MariaDB E2E failed: ' . $msg);
    }
}

$config = loadAppConfig();
$config['telegram']['bot_token'] = '123456:MARIADB_TEST_BOT_TOKEN';
$config['telegram']['scheduler_secret'] = 'mariadb_sched_secret';
$config['telegram']['max_retry_attempts'] = 3;

$pdo = getPdoConnection($config);
$suffix = bin2hex(random_bytes(3));
$username = "tg_mdb_{$suffix}";
$passed = 0;
$failed = 0;

$run = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
};

echo "=== Pengujian Integrasi Telegram + MariaDB 11 ===\n\n";

$reg = registerUser($pdo, $config, $username, 'TelegramPass123', 'TelegramPass123');
assertTg($reg['success'] === true, 'Seed user MariaDB harus berhasil');
$userId = (int) $reg['user_id'];

try {
    $run('1. Simpan Chat ID & aktifkan Telegram di MariaDB user_settings', function () use ($pdo, $userId): void {
        $res = updateUserSettings($pdo, $userId, 'Asia/Jakarta', '777888999', true);
        assertTg($res['success'] === true, 'Update settings harus berhasil');
        $settings = getUserSettings($pdo, $userId);
        assertTg($settings['telegram_chat_id'] === '777888999', 'Chat ID harus tersimpan');
        assertTg((int) $settings['telegram_enabled'] === 1, 'telegram_enabled harus 1');
    });

    $run('2. Pengiriman sukses, idempotensi, dan kegagalan + retry tercatat di MariaDB', function () use ($pdo, $config, $userId): void {
        $tOk = createTask($pdo, $userId, 'MariaDB Telegram Sukses');
        $tOkId = (int) $tOk['task_id'];

        $calls = 0;
        $okSender = static function () use (&$calls): array {
            $calls++;
            return ['ok' => true, 'error' => null];
        };

        $r1 = notifyTaskActionViaTelegram($pdo, $config, $userId, $tOkId, 'TASK_CREATED', $okSender);
        $r2 = notifyTaskActionViaTelegram($pdo, $config, $userId, $tOkId, 'TASK_CREATED', $okSender);
        assertTg($r1['status'] === 'SUCCESS' && $r2['status'] === 'SKIPPED' && $calls === 1, 'Pengiriman duplikat wajib dicegah di MariaDB');

        // Simulasi gagal lalu retry sukses
        $tRetry = createTask($pdo, $userId, 'MariaDB Telegram Retry');
        $tRetryId = (int) $tRetry['task_id'];
        $failSender = static function () use ($config): array {
            return ['ok' => false, 'error' => 'Timeout bot ' . $config['telegram']['bot_token']];
        };

        $f1 = notifyTaskActionViaTelegram($pdo, $config, $userId, $tRetryId, 'TASK_CREATED', $failSender);
        $s2 = notifyTaskActionViaTelegram($pdo, $config, $userId, $tRetryId, 'TASK_CREATED', $okSender);
        assertTg($f1['status'] === 'FAILED' && $s2['status'] === 'SUCCESS' && $s2['attempt_count'] === 2, 'Retry pada baris delivery MariaDB harus berhasil');

        $logs = getNotificationLogsByUser($pdo, $userId, 20);
        assertTg(count($logs) === 3, 'Harus tercatat 3 entri di notification_logs');
        foreach ($logs as $log) {
            assertTg(!str_contains((string) ($log['error_message'] ?? ''), $config['telegram']['bot_token']), 'Token bot tidak boleh ada di log DB');
        }
    });

    $run('3. External scheduler pada MariaDB hanya mengirim tugas aktif deadline & log bertahan saat tugas dihapus', function () use ($pdo, $config, $userId): void {
        $now = new DateTimeImmutable('2026-12-17 14:00:00', new DateTimeZone('Asia/Jakarta'));
        $tOver = createTask($pdo, $userId, 'MariaDB Overdue', null, null, '2026-12-17T10:00', 'Asia/Jakarta');
        $tOverId = (int) $tOver['task_id'];

        $okSender = static function (): array {
            return ['ok' => true, 'error' => null];
        };

        $s1 = runScheduledTelegramReminders($pdo, $config, $okSender, $now, 50, $userId);
        $s2 = runScheduledTelegramReminders($pdo, $config, $okSender, $now, 50, $userId);
        assertTg($s1['sent'] === 1 && $s2['sent'] === 0 && $s2['skipped'] === 1, 'Scheduler MariaDB wajib idempoten');

        deleteTask($pdo, $userId, $tOverId);
        $delivLeft = (int) $pdo->query("SELECT COUNT(*) FROM notification_deliveries WHERE task_id = {$tOverId}")->fetchColumn();
        $logsLeft = (int) $pdo->query("SELECT COUNT(*) FROM notification_logs WHERE user_id = {$userId} AND task_id IS NULL AND event_type = 'DEADLINE_OVERDUE'")->fetchColumn();
        assertTg($delivLeft === 0 && $logsLeft === 1, 'Cascade notification_deliveries & SET NULL notification_logs wajib sesuai ERD');
    });

    $run('4. HTTP endpoint scheduler_reminders.php mengembalikan 403 tanpa secret dan 200 JSON dengan header X-Scheduler-Secret valid', function (): void {
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        assertTg($publicDir !== false, 'Direktori public harus ditemukan');

        $port = 18926;
        $env = [];
        foreach (array_merge($_ENV, $_SERVER) as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $env[$k] = (string) $v;
            }
        }
        $env['SCHEDULER_SECRET'] = 'e2e_sched_secret_token';

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open(
            sprintf('php -d extension=pdo_mysql -S 127.0.0.1:%d -t %s', $port, escapeshellarg($publicDir)),
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
            $env
        );
        assertTg(is_resource($proc), 'Server scheduler uji harus berjalan');

        try {
            $ctxUnauth = stream_context_create([
                'http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 5],
            ]);
            $bodyUnauth = false;
            for ($i = 0; $i < 15; $i++) {
                $bodyUnauth = @file_get_contents("http://127.0.0.1:{$port}/actions/scheduler_reminders.php", false, $ctxUnauth);
                if ($bodyUnauth !== false && isset($http_response_header)) {
                    break;
                }
                usleep(100000);
            }
            assertTg(str_contains(implode("\n", $http_response_header ?? []), '403'), 'Tanpa header secret wajib HTTP 403');

            $ctxAuth = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "X-Scheduler-Secret: e2e_sched_secret_token\r\n",
                    'ignore_errors' => true,
                    'timeout' => 5,
                ],
            ]);
            $bodyAuth = @file_get_contents("http://127.0.0.1:{$port}/actions/scheduler_reminders.php", false, $ctxAuth);
            $headersAuth = implode("\n", $http_response_header ?? []);
            assertTg(str_contains($headersAuth, '200'), 'Dengan X-Scheduler-Secret valid wajib HTTP 200');
            $json = json_decode((string) $bodyAuth, true);
            assertTg(is_array($json) && ($json['ok'] ?? false) === true && isset($json['summary']), 'Response JSON scheduler wajib ok=true dengan summary');
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($proc);
            proc_close($proc);
        }
    });
} finally {
    $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
    $stmt->execute([$userId]);
}

echo "\nRingkasan Telegram MariaDB 11: {$passed} lulus, {$failed} gagal.\n";
exit($failed > 0 ? 1 : 0);
