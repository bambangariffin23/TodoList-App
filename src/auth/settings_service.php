<?php

declare(strict_types=1);

/**
 * Mengembalikan daftar zona waktu pilihan utama untuk dropdown pengaturan.
 *
 * @return array<string, string>
 */
function getCommonTimezones(): array
{
    return [
        'Asia/Jakarta' => 'WIB — Asia/Jakarta (UTC+07:00)',
        'Asia/Makassar' => 'WITA — Asia/Makassar (UTC+08:00)',
        'Asia/Jayapura' => 'WIT — Asia/Jayapura (UTC+09:00)',
        'Asia/Singapore' => 'SGT — Asia/Singapore (UTC+08:00)',
        'UTC' => 'UTC — Coordinated Universal Time (UTC+00:00)',
    ];
}

/**
 * Memvalidasi nama zona waktu IANA.
 */
function isValidTimezone(string $timezone): bool
{
    return $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true);
}

/**
 * Mengambil pengaturan pengguna (atau nilai default aman jika belum ada baris di user_settings).
 *
 * @return array{timezone: string, reminder_enabled: int, telegram_enabled: int, telegram_chat_id: ?string}
 */
function getUserSettings(PDO $pdo, int $userId): array
{
    $defaults = [
        'timezone' => 'Asia/Jakarta',
        'reminder_enabled' => 1,
        'telegram_enabled' => 0,
        'telegram_chat_id' => null,
    ];

    if ($userId <= 0) {
        return $defaults;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT timezone, reminder_enabled, telegram_enabled, telegram_chat_id
             FROM user_settings
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return $defaults;
        }

        $tz = (string) ($row['timezone'] ?? 'Asia/Jakarta');
        return [
            'timezone' => isValidTimezone($tz) ? $tz : 'Asia/Jakarta',
            'reminder_enabled' => (int) ($row['reminder_enabled'] ?? 1),
            'telegram_enabled' => (int) ($row['telegram_enabled'] ?? 0),
            'telegram_chat_id' => $row['telegram_chat_id'] !== null ? (string) $row['telegram_chat_id'] : null,
        ];
    } catch (PDOException $e) {
        error_log('Get user settings error: ' . $e->getMessage());
        return $defaults;
    }
}

/**
 * Mengambil zona waktu aktif pengguna (mengikuti pengaturan user, default Asia/Jakarta).
 */
function getUserTimezone(PDO $pdo, int $userId): string
{
    return getUserSettings($pdo, $userId)['timezone'];
}

/**
 * Menyimpan perubahan zona waktu pengguna ke user_settings.
 *
 * @return array{success: bool, message: string}
 */
function updateUserTimezone(PDO $pdo, int $userId, string $timezone): array
{
    if ($userId <= 0) {
        return [
            'success' => false,
            'message' => 'Pengguna tidak terautentikasi.',
        ];
    }

    $cleanTz = trim($timezone);
    if (!isValidTimezone($cleanTz)) {
        return [
            'success' => false,
            'message' => 'Zona waktu tidak valid.',
        ];
    }

    $now = nowDateTime();

    try {
        $checkStmt = $pdo->prepare('SELECT id FROM user_settings WHERE user_id = :user_id LIMIT 1');
        $checkStmt->execute([':user_id' => $userId]);
        $exists = $checkStmt->fetch();

        if (is_array($exists)) {
            $updateStmt = $pdo->prepare(
                'UPDATE user_settings SET timezone = :timezone, updated_at = :updated_at WHERE user_id = :user_id'
            );
            $updateStmt->execute([
                ':timezone' => $cleanTz,
                ':updated_at' => $now,
                ':user_id' => $userId,
            ]);
        } else {
            $insertStmt = $pdo->prepare(
                'INSERT INTO user_settings (user_id, telegram_chat_id, telegram_enabled, reminder_enabled, timezone, created_at, updated_at)
                 VALUES (:user_id, NULL, 0, 1, :timezone, :created_at, :updated_at)'
            );
            $insertStmt->execute([
                ':user_id' => $userId,
                ':timezone' => $cleanTz,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);
        }

        return [
            'success' => true,
            'message' => 'Pengaturan zona waktu berhasil disimpan.',
        ];
    } catch (PDOException $e) {
        error_log('Update user timezone error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal menyimpan pengaturan zona waktu.',
        ];
    }
}
