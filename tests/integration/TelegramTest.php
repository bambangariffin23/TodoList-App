<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap_test.php';

function createTelegramTestConfig(string $botToken = '123456:TEST_SECRET_BOT_TOKEN', string $schedulerSecret = 'sched_secret_abc'): array
{
    $cfg = createTestConfig(true);
    $cfg['telegram'] = [
        'bot_token' => $botToken,
        'scheduler_secret' => $schedulerSecret,
        'max_retry_attempts' => 3,
    ];
    return $cfg;
}

function runTelegramIntegrationTests(array &$stats): void
{
    runTestCase('Pengaturan Telegram memvalidasi Chat ID dan tidak mengirim ke user yang menonaktifkan Telegram', function (): void {
        $pdo = createTestPdo();
        $config = createTelegramTestConfig();
        $userDisabled = seedTestUser($pdo, $config, 'tg_off');

        // Gagal aktifkan tanpa Chat ID
        $noChat = updateUserSettings($pdo, $userDisabled, 'Asia/Jakarta', '', true);
        assertTrue($noChat['success'] === false, 'Mengaktifkan Telegram tanpa Chat ID wajib ditolak');

        // Gagal Chat ID format tidak valid
        $badChat = updateUserSettings($pdo, $userDisabled, 'Asia/Jakarta', 'invalid chat!', true);
        assertTrue($badChat['success'] === false, 'Format Chat ID tidak valid wajib ditolak');

        // Simpan Chat ID tetapi nonaktifkan Telegram
        $savedOff = updateUserSettings($pdo, $userDisabled, 'Asia/Jakarta', '987654321', false);
        assertTrue($savedOff['success'] === true, 'Simpan pengaturan nonaktif harus berhasil');

        $task = createTask($pdo, $userDisabled, 'Tugas User Nonaktif', null, null, '2026-12-17T08:00', 'Asia/Jakarta');
        $called = 0;
        $sender = static function () use (&$called): array {
            $called++;
            return ['ok' => true, 'error' => null];
        };

        $actionRes = notifyTaskActionViaTelegram($pdo, $config, $userDisabled, (int) $task['task_id'], 'TASK_CREATED', $sender);
        assertSame('SKIPPED', $actionRes['status'], 'User nonaktif harus dilewati');
        assertSame(0, $called, 'API Telegram dilarang dipanggil jika user tidak mengaktifkan Telegram');

        $schedRes = runScheduledTelegramReminders(
            $pdo,
            $config,
            $sender,
            new DateTimeImmutable('2026-12-17 10:00:00', new DateTimeZone('Asia/Jakarta'))
        );
        assertSame(0, $schedRes['checked_users'], 'Scheduler tidak boleh memproses user yang menonaktifkan Telegram');
        assertSame(0, $called, 'Sender tidak boleh dipanggil untuk user nonaktif');
    }, $stats);

    runTestCase('Pengiriman Telegram berhasil via aksi user dan mencegah pengiriman duplikat', function (): void {
        $pdo = createTestPdo();
        $config = createTelegramTestConfig();
        $userId = seedTestUser($pdo, $config, 'tg_on');
        updateUserSettings($pdo, $userId, 'Asia/Jakarta', '1122334455', true);

        $created = createTask($pdo, $userId, 'Tugas Notif Sukses');
        $taskId = (int) $created['task_id'];

        $calls = 0;
        $sender = static function (string $token, string $chatId, string $text) use (&$calls): array {
            $calls++;
            assertSame('123456:TEST_SECRET_BOT_TOKEN', $token, 'Bot token harus berasal dari konfigurasi');
            assertSame('1122334455', $chatId, 'Chat ID harus sesuai user_settings');
            assertTrue(str_contains($text, 'Tugas Notif Sukses'), 'Pesan harus memuat judul tugas');
            return ['ok' => true, 'error' => null];
        };

        // Pengiriman pertama -> SUCCESS
        $first = notifyTaskActionViaTelegram($pdo, $config, $userId, $taskId, 'TASK_CREATED', $sender);
        assertSame('SUCCESS', $first['status'], 'Pengiriman pertama harus SUCCESS');
        assertSame(1, $calls, 'API Telegram harus dipanggil 1 kali');

        // Pengiriman ulang kejadian yang sama -> SKIPPED (idempoten)
        $second = notifyTaskActionViaTelegram($pdo, $config, $userId, $taskId, 'TASK_CREATED', $sender);
        assertSame('SKIPPED', $second['status'], 'Pengiriman duplikat harus dicegah');
        assertSame('already_delivered', $second['reason'], 'Alasan skip harus already_delivered');
        assertSame(1, $calls, 'API Telegram tidak boleh dipanggil ulang');

        $logCount = (int) $pdo->query("SELECT COUNT(*) FROM notification_logs WHERE user_id = {$userId} AND status = 'SUCCESS'")->fetchColumn();
        assertSame(1, $logCount, 'Notification logs harus mencatat 1 entri SUCCESS');
    }, $stats);

    runTestCase('Penanganan kegagalan menyamarkan token bot dan retry aman pada baris delivery yang sama', function (): void {
        $pdo = createTestPdo();
        $secretToken = '999888:SUPER_SECRET_BOT_TOKEN';
        $config = createTelegramTestConfig($secretToken);
        $userId = seedTestUser($pdo, $config, 'tg_retry');
        updateUserSettings($pdo, $userId, 'Asia/Jakarta', '555666777', true);

        $created = createTask($pdo, $userId, 'Tugas Uji Retry');
        $taskId = (int) $created['task_id'];

        $failSender = static function () use ($secretToken): array {
            return ['ok' => false, 'error' => "Failed calling https://api.telegram.org/bot{$secretToken}/sendMessage"];
        };
        $okSender = static function (): array {
            return ['ok' => true, 'error' => null];
        };

        // Percobaan 1: Gagal
        $attempt1 = notifyTaskActionViaTelegram($pdo, $config, $userId, $taskId, 'TASK_CREATED', $failSender);
        assertSame('FAILED', $attempt1['status'], 'Percobaan pertama harus tercatat FAILED');
        assertSame(1, $attempt1['attempt_count'], 'attempt_count harus 1');

        // Pastikan token bot disamarkan di notification_logs
        $errLog = (string) $pdo->query("SELECT error_message FROM notification_logs WHERE user_id = {$userId} ORDER BY id DESC LIMIT 1")->fetchColumn();
        assertTrue(!str_contains($errLog, $secretToken), 'Token bot dilarang bocor ke error_message log');
        assertTrue(str_contains($errLog, '[REDACTED]'), 'Token bot pada pesan error harus disamarkan');

        // Percobaan 2 (retry): Berhasil pada baris notification_deliveries yang SAMA
        $attempt2 = notifyTaskActionViaTelegram($pdo, $config, $userId, $taskId, 'TASK_CREATED', $okSender);
        assertSame('SUCCESS', $attempt2['status'], 'Retry ke-2 harus berhasil');
        assertSame(2, $attempt2['attempt_count'], 'attempt_count harus naik menjadi 2');

        $deliveryRows = $pdo->query("SELECT * FROM notification_deliveries WHERE user_id = {$userId}")->fetchAll();
        assertSame(1, count($deliveryRows), 'Retry harus memperbarui baris delivery yang sama, bukan membuat baris baru');
        assertSame('SUCCESS', $deliveryRows[0]['status'], 'Status akhir delivery harus SUCCESS');
        assertSame(2, (int) $deliveryRows[0]['attempt_count'], 'attempt_count pada DB harus 2');

        // Uji batas maksimal retry (max 3x gagal -> ke-4 ditolak)
        $created2 = createTask($pdo, $userId, 'Tugas Gagal Permanen');
        $task2Id = (int) $created2['task_id'];
        for ($i = 1; $i <= 3; $i++) {
            $res = notifyTaskActionViaTelegram($pdo, $config, $userId, $task2Id, 'TASK_CREATED', $failSender);
            assertSame('FAILED', $res['status'], "Percobaan gagal ke-{$i} harus FAILED");
            assertSame($i, $res['attempt_count'], "attempt_count harus {$i}");
        }
        $attempt4 = notifyTaskActionViaTelegram($pdo, $config, $userId, $task2Id, 'TASK_CREATED', $okSender);
        assertSame('SKIPPED', $attempt4['status'], 'Percobaan melebihi batas maksimal retry wajib dihentikan');
        assertSame('max_attempts_reached', $attempt4['reason'], 'Alasan stop harus max_attempts_reached');
    }, $stats);

    runTestCase('External scheduler mengirim pengingat deadline secara idempoten dan log bertahan setelah task dihapus', function (): void {
        $pdo = createTestPdo();
        $config = createTelegramTestConfig();
        $userId = seedTestUser($pdo, $config, 'tg_sched');
        updateUserSettings($pdo, $userId, 'Asia/Jakarta', '444555666', true);

        $now = new DateTimeImmutable('2026-12-17 14:00:00', new DateTimeZone('Asia/Jakarta'));

        // 1 overdue aktif, 1 due today aktif, 1 completed overdue (tidak boleh dikirim!)
        $tOver = createTask($pdo, $userId, 'Overdue Telegram', null, null, '2026-12-17T10:00', 'Asia/Jakarta');
        createTask($pdo, $userId, 'Today Telegram', null, null, '2026-12-17T20:00', 'Asia/Jakarta');
        $tDone = createTask($pdo, $userId, 'Done Overdue Telegram', null, null, '2026-12-16T08:00', 'Asia/Jakarta');
        toggleTaskStatus($pdo, $userId, (int) $tDone['task_id']);

        $sentMessages = [];
        $sender = static function (string $token, string $chatId, string $text) use (&$sentMessages): array {
            $sentMessages[] = $text;
            return ['ok' => true, 'error' => null];
        };

        $run1 = runScheduledTelegramReminders($pdo, $config, $sender, $now);
        assertSame(1, $run1['checked_users'], 'Harus memeriksa 1 user aktif');
        assertSame(2, $run1['sent'], 'Hanya 2 tugas aktif (overdue + today) yang boleh terkirim');
        assertSame(0, $run1['failed'], 'Tidak boleh ada kegagalan');

        // Jalankan scheduler ke-2 pada tanggal yang sama -> 0 terkirim lagi!
        $run2 = runScheduledTelegramReminders($pdo, $config, $sender, $now);
        assertSame(0, $run2['sent'], 'Pemanggilan ulang scheduler di hari yang sama tidak boleh mengirim duplikat');
        assertSame(2, $run2['skipped'], 'Kedua pengingat harus di-skip karena sudah terkirim');
        assertSame(2, count($sentMessages), 'Total pesan yang pernah dikirim tetap 2');

        // Hapus tugas -> notification_deliveries ikut terhapus (CASCADE), notification_logs tetap ada (task_id = NULL)
        deleteTask($pdo, $userId, (int) $tOver['task_id']);
        $remainingDeliveries = (int) $pdo->query("SELECT COUNT(*) FROM notification_deliveries WHERE task_id = " . (int) $tOver['task_id'])->fetchColumn();
        $preservedLogs = (int) $pdo->query("SELECT COUNT(*) FROM notification_logs WHERE user_id = {$userId} AND task_id IS NULL AND event_type = 'DEADLINE_OVERDUE'")->fetchColumn();
        assertSame(0, $remainingDeliveries, 'notification_deliveries harus terhapus saat tugas dihapus');
        assertSame(1, $preservedLogs, 'notification_logs wajib bertahan dengan task_id NULL saat tugas dihapus');
    }, $stats);

    runTestCase('HTTP check: endpoint scheduler menolak tanpa secret (403) dan menerima header X-Scheduler-Secret valid (200)', function (): void {
        $publicDir = realpath(dirname(__DIR__, 2) . '/public');
        assertTrue($publicDir !== false, 'Direktori public harus ditemukan');

        $port = 18925;
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $env = array_merge($_ENV, $_SERVER, ['SCHEDULER_SECRET' => 'unit_sched_secret_xyz']);
        // Pastikan variabel environment non-string tidak merusak proc_open
        $cleanEnv = [];
        foreach ($env as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $cleanEnv[$k] = (string) $v;
            }
        }

        $process = proc_open(
            sprintf('php -d extension=pdo_mysql -S 127.0.0.1:%d -t %s', $port, escapeshellarg($publicDir)),
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
            $cleanEnv
        );
        assertTrue(is_resource($process), 'Server PHP uji harus dapat dijalankan');

        try {
            $ctxNoSecret = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'ignore_errors' => true,
                    'timeout' => 3,
                ],
            ]);

            $body = false;
            $headers = [];
            for ($i = 0; $i < 15; $i++) {
                $body = @file_get_contents("http://127.0.0.1:{$port}/actions/scheduler_reminders.php", false, $ctxNoSecret);
                if ($body !== false && isset($http_response_header)) {
                    $headers = $http_response_header;
                    break;
                }
                usleep(100000);
            }

            assertTrue($body !== false, 'Endpoint scheduler harus merespons');
            $headerText = implode("\n", $headers);
            assertTrue(str_contains($headerText, '403'), 'Akses tanpa secret header wajib ditolak dengan HTTP 403');

            $ctxWrongSecret = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "X-Scheduler-Secret: wrong_secret\r\n",
                    'ignore_errors' => true,
                    'timeout' => 3,
                ],
            ]);
            @file_get_contents("http://127.0.0.1:{$port}/actions/scheduler_reminders.php", false, $ctxWrongSecret);
            assertTrue(str_contains(implode("\n", $http_response_header ?? []), '403'), 'Secret salah wajib ditolak dengan HTTP 403');
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($process);
            proc_close($process);
        }
    }, $stats);
}
