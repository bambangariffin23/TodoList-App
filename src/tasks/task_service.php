<?php

declare(strict_types=1);

/**
 * Memvalidasi input pembuatan tugas MVP di sisi server.
 *
 * @return array{valid: bool, title: string, description: ?string, message: string}
 */
function validateTaskInput(string $title, ?string $description = null): array
{
    $cleanTitle = trim($title);

    if ($cleanTitle === '') {
        return [
            'valid' => false,
            'title' => '',
            'description' => null,
            'message' => 'Judul tugas wajib diisi.',
        ];
    }

    $titleLength = function_exists('mb_strlen') ? mb_strlen($cleanTitle, 'UTF-8') : strlen($cleanTitle);
    if ($titleLength > 150) {
        return [
            'valid' => false,
            'title' => $cleanTitle,
            'description' => null,
            'message' => 'Judul tugas maksimal 150 karakter.',
        ];
    }

    $cleanDescription = $description !== null ? trim($description) : null;
    if ($cleanDescription === '') {
        $cleanDescription = null;
    } elseif ($cleanDescription !== null && strlen($cleanDescription) > 65535) {
        return [
            'valid' => false,
            'title' => $cleanTitle,
            'description' => null,
            'message' => 'Deskripsi tugas terlalu panjang (maksimal 65.535 byte).',
        ];
    }

    return [
        'valid' => true,
        'title' => $cleanTitle,
        'description' => $cleanDescription,
        'message' => '',
    ];
}

/**
 * Membuat tugas baru milik pengguna terautentikasi dengan status awal aktif.
 *
 * @return array{success: bool, task_id?: int, message: string}
 */
function createTask(PDO $pdo, int $userId, string $title, ?string $description = null): array
{
    if ($userId <= 0) {
        return [
            'success' => false,
            'message' => 'Pengguna tidak terautentikasi.',
        ];
    }

    $validation = validateTaskInput($title, $description);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    $now = nowDateTime();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO tasks (user_id, title, description, is_completed, sort_order, completed_at, created_at, updated_at)
             VALUES (:user_id, :title, :description, 0, 0, NULL, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':title' => $validation['title'],
            ':description' => $validation['description'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return [
            'success' => true,
            'task_id' => (int) $pdo->lastInsertId(),
            'message' => 'Tugas berhasil ditambahkan.',
        ];
    } catch (PDOException $e) {
        error_log('Create task error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal menambahkan tugas. Silakan coba lagi.',
        ];
    }
}

/**
 * Mengambil seluruh tugas milik pengguna tertentu:
 * 1) Tugas aktif lebih dahulu (is_completed ASC)
 * 2) Tugas terbaru lebih dahulu dalam tiap kelompok (created_at DESC, id DESC)
 *
 * @return array<int, array<string, mixed>>
 */
function getTasksByUser(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, user_id, title, description, is_completed, sort_order, completed_at, created_at, updated_at
             FROM tasks
             WHERE user_id = :user_id
             ORDER BY is_completed ASC, created_at DESC, id DESC'
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Get tasks error: ' . $e->getMessage());
        throw new RuntimeException('Gagal mengambil daftar tugas.', 0, $e);
    }
}

/**
 * Mengubah status tugas (aktif <-> selesai) dengan validasi kepemilikan user_id
 * dan pembaruan completed_at secara konsisten.
 *
 * @return array{success: bool, is_completed?: int, message: string}
 */
function toggleTaskStatus(PDO $pdo, int $userId, int $taskId): array
{
    if ($userId <= 0 || $taskId <= 0) {
        return [
            'success' => false,
            'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    try {
        $findStmt = $pdo->prepare(
            'SELECT id, is_completed FROM tasks WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $findStmt->execute([
            ':id' => $taskId,
            ':user_id' => $userId,
        ]);

        $task = $findStmt->fetch();
        if (!is_array($task)) {
            return [
                'success' => false,
                'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
            ];
        }

        $nextCompleted = ((int) $task['is_completed'] === 1) ? 0 : 1;
        $now = nowDateTime();
        $completedAt = ($nextCompleted === 1) ? $now : null;

        $updateStmt = $pdo->prepare(
            'UPDATE tasks
             SET is_completed = :is_completed,
                 completed_at = :completed_at,
                 updated_at = :updated_at
             WHERE id = :id AND user_id = :user_id'
        );
        $updateStmt->execute([
            ':is_completed' => $nextCompleted,
            ':completed_at' => $completedAt,
            ':updated_at' => $now,
            ':id' => $taskId,
            ':user_id' => $userId,
        ]);

        return [
            'success' => true,
            'is_completed' => $nextCompleted,
            'message' => $nextCompleted === 1
                ? 'Tugas ditandai selesai.'
                : 'Tugas diaktifkan kembali.',
        ];
    } catch (PDOException $e) {
        error_log('Toggle task error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal memperbarui status tugas. Silakan coba lagi.',
        ];
    }
}

/**
 * Menghapus tugas hanya jika dimiliki oleh pengguna terautentikasi.
 *
 * @return array{success: bool, message: string}
 */
function deleteTask(PDO $pdo, int $userId, int $taskId): array
{
    if ($userId <= 0 || $taskId <= 0) {
        return [
            'success' => false,
            'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM tasks WHERE id = :id AND user_id = :user_id');
        $stmt->execute([
            ':id' => $taskId,
            ':user_id' => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            return [
                'success' => false,
                'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
            ];
        }

        return [
            'success' => true,
            'message' => 'Tugas berhasil dihapus.',
        ];
    } catch (PDOException $e) {
        error_log('Delete task error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal menghapus tugas. Silakan coba lagi.',
        ];
    }
}
