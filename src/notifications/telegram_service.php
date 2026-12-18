<?php

declare(strict_types=1);

/**
 * Menghapus kemunculan token rahasia dari pesan kesalahan sebelum disimpan ke log.
 */
function sanitizeTelegramError(string $error, string $botToken = ''): string
{
    $clean = trim($error);
    if ($botToken !== '') {
        $clean = str_replace($botToken, '[REDACTED]', $clean);
    }

    if (strlen($clean) > 1000) {
        $clean = substr($clean, 0, 1000) . '...';
    }

    return $clean;
}

/**
 * Mengirim pesan melalui Telegram Bot API menggunakan cURL dengan timeout pendek
 * agar ramah batas eksekusi shared hosting.
 *
 * @return array{ok: bool, error: ?string}
 */
function sendTelegramApiMessage(string $botToken, string $chatId, string $text): array
{
    if ($botToken === '' || $chatId === '') {
        return ['ok' => false, 'error' => 'Konfigurasi token bot atau Chat ID tidak lengkap.'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi PHP cURL tidak tersedia di server.'];
    }

    $url = 'https://api.telegram.org/bot' . rawurlencode($botToken) . '/sendMessage';
    $payload = http_build_query([
        'chat_id' => $chatId,
        'text' => $text,
        'disable_web_page_preview' => 'true',
    ]);

    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'Gagal menginisialisasi koneksi HTTP keluar.'];
    }

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $responseBody = curl_exec($ch);
    if ($responseBody === false) {
        $curlError = curl_error($ch);
        curl_close($ch);
        return [
            'ok' => false,
            'error' => sanitizeTelegramError('Koneksi Telegram gagal: ' . $curlError, $botToken),
        ];
    }

    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $decoded = json_decode((string) $responseBody, true);
    if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded) && ($decoded['ok'] ?? false) === true) {
        return ['ok' => true, 'error' => null];
    }

    $apiDescription = is_array($decoded) && isset($decoded['description'])
        ? (string) $decoded['description']
        : "HTTP {$httpCode}";

    return [
        'ok' => false,
        'error' => sanitizeTelegramError('Telegram API error: ' . $apiDescription, $botToken),
    ];
}

/**
 * Menghasilkan occurrence_key deterministik untuk menjaga idempotensi pengiriman.
 */
function buildTelegramOccurrenceKey(int $taskId, string $eventType, ?string $localDate = null): string
{
    $cleanEvent = preg_replace('/[^A-Z0-9_]/', '', strtoupper($eventType)) ?: 'EVENT';
    $key = ($localDate !== null && $localDate !== '')
        ? sprintf('task:%d:%s:%s', $taskId, $cleanEvent, $localDate)
        : sprintf('task:%d:%s', $taskId, $cleanEvent);

    return substr($key, 0, 120);
}

/**
 * Menyusun isi pesan Telegram yang ringkas dan aman berdasarkan jenis kejadian.
 *
 * @param array<string, mixed> $task
 */
function formatTaskTelegramMessage(array $task, string $eventType, string $userTimezone = 'Asia/Jakarta'): string
{
    $title = (string) ($task['title'] ?? 'Tugas');
    $dueFormatted = !empty($task['due_at'])
        ? formatDateTimeForUser((string) $task['due_at'], $userTimezone)
        : null;

    switch ($eventType) {
        case 'TASK_CREATED':
            $msg = "[To-Do List] Tugas baru ditambahkan: {$title}";
            if ($dueFormatted !== null) {
                $msg .= "\nTenggat ({$userTimezone}): {$dueFormatted}";
            }
            return $msg;

        case 'TASK_COMPLETED':
            return "[To-Do List] Tugas selesai: {$title}";

        case 'DEADLINE_TODAY':
            $suffix = $dueFormatted !== null ? " ({$dueFormatted} {$userTimezone})" : '';
            return "[Pengingat Hari Ini] Tugas jatuh tempo hari ini: {$title}{$suffix}";

        case 'DEADLINE_OVERDUE':
            $suffix = $dueFormatted !== null ? " ({$dueFormatted} {$userTimezone})" : '';
            return "[Deadline Terlewat] Tugas belum selesai: {$title}{$suffix}";

        default:
            return "[To-Do List] {$title}";
    }
}

/**
 * Mencatat satu entri upaya pengiriman ke tabel notification_logs.
 */
function insertNotificationLog(
    PDO $pdo,
    int $userId,
    ?int $taskId,
    string $channel,
    string $eventType,
    string $status,
    ?string $message,
    ?string $errorMessage,
    ?string $sentAt
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO notification_logs (user_id, task_id, channel, event_type, status, message, error_message, sent_at, created_at)
             VALUES (:user_id, :task_id, :channel, :event_type, :status, :message, :error_message, :sent_at, :created_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':task_id' => $taskId,
            ':channel' => $channel,
            ':event_type' => $eventType,
            ':status' => $status,
            ':message' => $message,
            ':error_message' => $errorMessage,
            ':sent_at' => $sentAt,
            ':created_at' => nowDateTime(),
        ]);
    } catch (PDOException $e) {
        error_log('Insert notification log error: ' . $e->getMessage());
    }
}

/**
 * Mengklaim atau mencoba ulang (secara atomik dan idempoten) pengiriman notifikasi Telegram
 * untuk sebuah tugas melalui tabel notification_deliveries & notification_logs.
 *
 * @param array<string, mixed> $config
 * @param array<string, mixed> $task
 * @return array{status: string, reason?: string, attempt_count?: int, error?: ?string}
 */
function dispatchTaskTelegramNotification(
    PDO $pdo,
    array $config,
    int $userId,
    array $task,
    string $eventType,
    string $occurrenceKey,
    ?callable $httpSender = null
): array {
    $taskId = (int) ($task['id'] ?? 0);
    if ($userId <= 0 || $taskId <= 0) {
        return ['status' => 'SKIPPED', 'reason' => 'invalid_target'];
    }

    $settings = getUserSettings($pdo, $userId);
    if ((int) ($settings['telegram_enabled'] ?? 0) !== 1) {
        return ['status' => 'SKIPPED', 'reason' => 'telegram_disabled'];
    }

    $chatId = trim((string) ($settings['telegram_chat_id'] ?? ''));
    if ($chatId === '') {
        return ['status' => 'SKIPPED', 'reason' => 'missing_chat_id'];
    }

    $botToken = trim((string) ($config['telegram']['bot_token'] ?? ''));
    if ($botToken === '') {
        return ['status' => 'SKIPPED', 'reason' => 'missing_bot_token'];
    }

    $maxAttempts = max(1, (int) ($config['telegram']['max_retry_attempts'] ?? 3));
    $channel = 'TELEGRAM';
    $now = nowDateTime();
    $deliveryId = 0;
    $attemptCount = 1;

    try {
        $findStmt = $pdo->prepare(
            'SELECT id, status, attempt_count
             FROM notification_deliveries
             WHERE user_id = :user_id AND channel = :channel AND occurrence_key = :occurrence_key
             LIMIT 1'
        );
        $findStmt->execute([
            ':user_id' => $userId,
            ':channel' => $channel,
            ':occurrence_key' => $occurrenceKey,
        ]);
        $existing = $findStmt->fetch();

        if (!is_array($existing)) {
            $insertStmt = $pdo->prepare(
                'INSERT INTO notification_deliveries
                    (user_id, task_id, channel, event_type, occurrence_key, status, attempt_count, last_attempt_at, created_at, updated_at)
                 VALUES
                    (:user_id, :task_id, :channel, :event_type, :occurrence_key, \'PENDING\', 1, :last_attempt_at, :created_at, :updated_at)'
            );
            $insertStmt->execute([
                ':user_id' => $userId,
                ':task_id' => $taskId,
                ':channel' => $channel,
                ':event_type' => $eventType,
                ':occurrence_key' => $occurrenceKey,
                ':last_attempt_at' => $now,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
            $deliveryId = (int) $pdo->lastInsertId();
            $attemptCount = 1;
        } else {
            $currentStatus = (string) $existing['status'];
            $currentAttempts = (int) $existing['attempt_count'];
            $deliveryId = (int) $existing['id'];

            if ($currentStatus === 'SUCCESS') {
                return ['status' => 'SKIPPED', 'reason' => 'already_delivered', 'attempt_count' => $currentAttempts];
            }

            if ($currentStatus === 'PENDING') {
                return ['status' => 'SKIPPED', 'reason' => 'in_progress', 'attempt_count' => $currentAttempts];
            }

            if ($currentAttempts >= $maxAttempts) {
                return ['status' => 'SKIPPED', 'reason' => 'max_attempts_reached', 'attempt_count' => $currentAttempts];
            }

            $claimStmt = $pdo->prepare(
                'UPDATE notification_deliveries
                 SET status = \'PENDING\',
                     attempt_count = attempt_count + 1,
                     last_attempt_at = :last_attempt_at,
                     updated_at = :updated_at
                 WHERE id = :id
                   AND status = \'FAILED\'
                   AND attempt_count < :max_attempts'
            );
            $claimStmt->execute([
                ':last_attempt_at' => $now,
                ':updated_at' => $now,
                ':id' => $deliveryId,
                ':max_attempts' => $maxAttempts,
            ]);

            if ($claimStmt->rowCount() === 0) {
                return ['status' => 'SKIPPED', 'reason' => 'duplicate_prevented'];
            }

            $attemptCount = $currentAttempts + 1;
        }
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return ['status' => 'SKIPPED', 'reason' => 'duplicate_prevented'];
        }

        error_log('Notification delivery claim error: ' . $e->getMessage());
        return ['status' => 'FAILED', 'reason' => 'db_error', 'error' => 'Gagal mencatat antrean notifikasi.'];
    }

    $message = formatTaskTelegramMessage($task, $eventType, (string) $settings['timezone']);
    $sender = $httpSender ?? 'sendTelegramApiMessage';

    try {
        $sendResult = $sender($botToken, $chatId, $message);
    } catch (Throwable $e) {
        $sendResult = [
            'ok' => false,
            'error' => sanitizeTelegramError($e->getMessage(), $botToken),
        ];
    }

    $isOk = is_array($sendResult) && (($sendResult['ok'] ?? false) === true);
    $finishNow = nowDateTime();

    if ($isOk) {
        $updateOk = $pdo->prepare(
            'UPDATE notification_deliveries SET status = \'SUCCESS\', updated_at = :updated_at WHERE id = :id'
        );
        $updateOk->execute([':updated_at' => $finishNow, ':id' => $deliveryId]);

        insertNotificationLog($pdo, $userId, $taskId, $channel, $eventType, 'SUCCESS', $message, null, $finishNow);

        return ['status' => 'SUCCESS', 'attempt_count' => $attemptCount, 'error' => null];
    }

    $errorMessage = sanitizeTelegramError(
        (string) ($sendResult['error'] ?? 'Pengiriman Telegram gagal.'),
        $botToken
    );

    $updateFail = $pdo->prepare(
        'UPDATE notification_deliveries SET status = \'FAILED\', updated_at = :updated_at WHERE id = :id'
    );
    $updateFail->execute([':updated_at' => $finishNow, ':id' => $deliveryId]);

    insertNotificationLog($pdo, $userId, $taskId, $channel, $eventType, 'FAILED', $message, $errorMessage, null);

    return ['status' => 'FAILED', 'attempt_count' => $attemptCount, 'error' => $errorMessage];
}

/**
 * Memicu notifikasi Telegram berbasis aksi pengguna (create/complete) tanpa mengganggu alur CRUD utama.
 *
 * @param array<string, mixed> $config
 * @return array{status: string, reason?: string, attempt_count?: int, error?: ?string}
 */
function notifyTaskActionViaTelegram(
    PDO $pdo,
    array $config,
    int $userId,
    int $taskId,
    string $eventType,
    ?callable $httpSender = null
): array {
    $task = getTaskByIdForUser($pdo, $userId, $taskId);
    if ($task === null) {
        return ['status' => 'SKIPPED', 'reason' => 'task_not_found'];
    }

    $occurrenceKey = buildTelegramOccurrenceKey($taskId, $eventType);
    return dispatchTaskTelegramNotification($pdo, $config, $userId, $task, $eventType, $occurrenceKey, $httpSender);
}

/**
 * Mengirim pesan uji langsung dari halaman Pengaturan pengguna dan mencatat log (tanpa task_id).
 *
 * @param array<string, mixed> $config
 * @return array{success: bool, message: string}
 */
function sendTelegramTestMessage(
    PDO $pdo,
    array $config,
    int $userId,
    ?callable $httpSender = null
): array {
    $settings = getUserSettings($pdo, $userId);
    if ((int) ($settings['telegram_enabled'] ?? 0) !== 1) {
        return ['success' => false, 'message' => 'Aktifkan integrasi Telegram terlebih dahulu.'];
    }

    $chatId = trim((string) ($settings['telegram_chat_id'] ?? ''));
    if ($chatId === '') {
        return ['success' => false, 'message' => 'Telegram Chat ID belum diisi.'];
    }

    $botToken = trim((string) ($config['telegram']['bot_token'] ?? ''));
    if ($botToken === '') {
        return ['success' => false, 'message' => 'Token bot Telegram belum dikonfigurasi di server.'];
    }

    $message = '[To-Do List] Uji koneksi notifikasi Telegram berhasil (' . formatDateTimeForUser(nowDateTime(), (string) $settings['timezone']) . ').';
    $sender = $httpSender ?? 'sendTelegramApiMessage';

    try {
        $sendResult = $sender($botToken, $chatId, $message);
    } catch (Throwable $e) {
        $sendResult = ['ok' => false, 'error' => sanitizeTelegramError($e->getMessage(), $botToken)];
    }

    $isOk = is_array($sendResult) && (($sendResult['ok'] ?? false) === true);
    $now = nowDateTime();

    if ($isOk) {
        insertNotificationLog($pdo, $userId, null, 'TELEGRAM', 'TEST_NOTIFICATION', 'SUCCESS', $message, null, $now);
        return ['success' => true, 'message' => 'Pesan uji Telegram berhasil dikirim.'];
    }

    $errorMessage = sanitizeTelegramError(
        (string) ($sendResult['error'] ?? 'Pengiriman uji Telegram gagal.'),
        $botToken
    );
    insertNotificationLog($pdo, $userId, null, 'TELEGRAM', 'TEST_NOTIFICATION', 'FAILED', $message, $errorMessage, null);

    return ['success' => false, 'message' => 'Gagal mengirim pesan uji Telegram. Periksa Chat ID dan konfigurasi server.'];
}

/**
 * Menjalankan pemeriksaan pengingat deadline berkala untuk dipanggil oleh External Scheduler.
 * Hanya memproses pengguna yang mengaktifkan Telegram & memiliki Chat ID.
 *
 * @param array<string, mixed> $config
 * @return array{checked_users: int, sent: int, failed: int, skipped: int}
 */
function runScheduledTelegramReminders(
    PDO $pdo,
    array $config,
    ?callable $httpSender = null,
    ?DateTimeImmutable $nowOverride = null,
    int $maxDispatchesPerRun = 50,
    ?int $onlyUserId = null
): array {
    $summary = [
        'checked_users' => 0,
        'sent' => 0,
        'failed' => 0,
        'skipped' => 0,
    ];

    if (trim((string) ($config['telegram']['bot_token'] ?? '')) === '') {
        return $summary;
    }

    try {
        if ($onlyUserId !== null && $onlyUserId > 0) {
            $userStmt = $pdo->prepare(
                "SELECT user_id, timezone
                 FROM user_settings
                 WHERE user_id = :user_id
                   AND telegram_enabled = 1
                   AND reminder_enabled = 1
                   AND telegram_chat_id IS NOT NULL
                   AND telegram_chat_id <> ''"
            );
            $userStmt->execute([':user_id' => $onlyUserId]);
        } else {
            $userStmt = $pdo->query(
                "SELECT user_id, timezone
                 FROM user_settings
                 WHERE telegram_enabled = 1
                   AND reminder_enabled = 1
                   AND telegram_chat_id IS NOT NULL
                   AND telegram_chat_id <> ''"
            );
        }
        $enabledUsers = $userStmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Scheduler fetch users error: ' . $e->getMessage());
        return $summary;
    }

    $storageTz = new DateTimeZone('Asia/Jakarta');
    $baseNow = $nowOverride ?? new DateTimeImmutable('now', $storageTz);
    $processedDispatches = 0;

    foreach ($enabledUsers as $userRow) {
        $summary['checked_users']++;
        $uid = (int) $userRow['user_id'];
        $tz = isValidTimezone((string) ($userRow['timezone'] ?? ''))
            ? (string) $userRow['timezone']
            : 'Asia/Jakarta';
        $localDate = $baseNow->setTimezone(new DateTimeZone($tz))->format('Y-m-d');

        $reminders = getInAppDeadlineReminders($pdo, $uid, $tz, $baseNow);

        $queue = [
            'DEADLINE_OVERDUE' => $reminders['overdue'],
            'DEADLINE_TODAY' => $reminders['due_today'],
        ];

        foreach ($queue as $eventType => $items) {
            foreach ($items as $item) {
                if ($processedDispatches >= $maxDispatchesPerRun) {
                    return $summary;
                }

                $taskId = (int) $item['id'];
                $occurrenceKey = buildTelegramOccurrenceKey($taskId, $eventType, $localDate);
                $res = dispatchTaskTelegramNotification(
                    $pdo,
                    $config,
                    $uid,
                    [
                        'id' => $taskId,
                        'title' => (string) $item['title'],
                        'due_at' => (string) $item['due_at'],
                    ],
                    $eventType,
                    $occurrenceKey,
                    $httpSender
                );

                if ($res['status'] === 'SUCCESS') {
                    $summary['sent']++;
                    $processedDispatches++;
                } elseif ($res['status'] === 'FAILED') {
                    $summary['failed']++;
                    $processedDispatches++;
                } else {
                    $summary['skipped']++;
                }
            }
        }
    }

    return $summary;
}

/**
 * Mengambil riwayat log notifikasi terbaru milik pengguna (maks. 20 baris).
 *
 * @return array<int, array<string, mixed>>
 */
function getNotificationLogsByUser(PDO $pdo, int $userId, int $limit = 20): array
{
    if ($userId <= 0) {
        return [];
    }

    $safeLimit = max(1, min(50, $limit));

    try {
        $stmt = $pdo->prepare(
            "SELECT nl.id, nl.task_id, t.title AS task_title, nl.channel, nl.event_type,
                    nl.status, nl.message, nl.error_message, nl.sent_at, nl.created_at
             FROM notification_logs nl
             LEFT JOIN tasks t ON t.id = nl.task_id AND t.user_id = nl.user_id
             WHERE nl.user_id = :user_id
             ORDER BY nl.created_at DESC, nl.id DESC
             LIMIT {$safeLimit}"
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Get notification logs error: ' . $e->getMessage());
        return [];
    }
}
