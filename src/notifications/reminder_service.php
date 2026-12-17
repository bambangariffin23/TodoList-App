<?php

declare(strict_types=1);

/**
 * Mengklasifikasikan status deadline tugas aktif berdasarkan zona waktu pengguna.
 * Tugas selesai selalu mengembalikan null (tidak boleh ditandai overdue/due_today).
 *
 * @param array<string, mixed> $task
 */
function classifyTaskDeadlineStatus(
    array $task,
    string $userTimezone = 'Asia/Jakarta',
    ?DateTimeImmutable $nowOverride = null
): ?string {
    if ((int) ($task['is_completed'] ?? 0) === 1) {
        return null;
    }

    $dueRaw = $task['due_at'] ?? null;
    if (!is_string($dueRaw) || trim($dueRaw) === '') {
        return null;
    }

    $tzName = isValidTimezone($userTimezone) ? $userTimezone : 'Asia/Jakarta';
    $storageTz = new DateTimeZone('Asia/Jakarta');
    $userTz = new DateTimeZone($tzName);

    $dueStorage = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dueRaw, $storageTz);
    if (!$dueStorage instanceof DateTimeImmutable) {
        return null;
    }

    $dueLocal = $dueStorage->setTimezone($userTz);
    $nowLocal = ($nowOverride ?? new DateTimeImmutable('now', $storageTz))->setTimezone($userTz);

    if ($dueLocal < $nowLocal) {
        return 'overdue';
    }

    if ($dueLocal->format('Y-m-d') === $nowLocal->format('Y-m-d')) {
        return 'due_today';
    }

    return null;
}

/**
 * Memeriksa tugas aktif yang jatuh tempo hari ini atau telah melewati deadline
 * saat halaman dashboard dibuka (tanpa polling berkala).
 *
 * @return array{overdue: array<int, array<string, mixed>>, due_today: array<int, array<string, mixed>>}
 */
function getInAppDeadlineReminders(
    PDO $pdo,
    int $userId,
    string $userTimezone = 'Asia/Jakarta',
    ?DateTimeImmutable $nowOverride = null
): array {
    $empty = [
        'overdue' => [],
        'due_today' => [],
    ];

    if ($userId <= 0) {
        return $empty;
    }

    $tzName = isValidTimezone($userTimezone) ? $userTimezone : 'Asia/Jakarta';

    try {
        $stmt = $pdo->prepare(
            'SELECT id, title, due_at, is_completed
             FROM tasks
             WHERE user_id = :user_id
               AND is_completed = 0
               AND due_at IS NOT NULL
             ORDER BY due_at ASC, id ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Get deadline reminders error: ' . $e->getMessage());
        return $empty;
    }

    $result = $empty;

    foreach ($rows as $row) {
        $status = classifyTaskDeadlineStatus($row, $tzName, $nowOverride);
        if ($status === null) {
            continue;
        }

        $entry = [
            'id' => (int) $row['id'],
            'title' => (string) $row['title'],
            'due_at' => (string) $row['due_at'],
            'due_display' => formatDateTimeForUser((string) $row['due_at'], $tzName),
        ];

        $result[$status][] = $entry;
    }

    return $result;
}
