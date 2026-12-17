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
function createTask(
    PDO $pdo,
    int $userId,
    string $title,
    ?string $description = null,
    ?int $categoryId = null,
    ?string $dueAtInput = null,
    string $userTimezone = 'Asia/Jakarta'
): array {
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

    if ($categoryId !== null && !userOwnsCategory($pdo, $userId, $categoryId)) {
        return [
            'success' => false,
            'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    $dueValidation = parseUserDueAt($dueAtInput, $userTimezone);
    if (!$dueValidation['valid']) {
        return [
            'success' => false,
            'message' => $dueValidation['message'],
        ];
    }

    $now = nowDateTime();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO tasks (user_id, category_id, title, description, is_completed, sort_order, due_at, completed_at, created_at, updated_at)
             VALUES (:user_id, :category_id, :title, :description, 0, 0, :due_at, NULL, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':category_id' => $categoryId,
            ':title' => $validation['title'],
            ':description' => $validation['description'],
            ':due_at' => $dueValidation['due_at'],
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
 * Menormalkan nilai filter status tugas agar hanya menerima nilai yang sah.
 */
function normalizeStatusFilter(?string $filter): string
{
    $value = strtolower(trim((string) ($filter ?? '')));
    return in_array($value, ['all', 'active', 'completed'], true) ? $value : 'all';
}

/**
 * Mengambil ringkasan jumlah tugas (total, aktif, selesai) milik pengguna.
 *
 * @return array{total: int, active: int, completed: int}
 */
function getTaskStatsByUser(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return ['total' => 0, 'active' => 0, 'completed' => 0];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN is_completed = 0 THEN 1 ELSE 0 END), 0) AS active_count,
                COALESCE(SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END), 0) AS completed_count
             FROM tasks
             WHERE user_id = :user_id'
        );
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active_count'] ?? 0),
            'completed' => (int) ($row['completed_count'] ?? 0),
        ];
    } catch (PDOException $e) {
        error_log('Get task stats error: ' . $e->getMessage());
        throw new RuntimeException('Gagal mengambil statistik tugas.', 0, $e);
    }
}

/**
 * Mengambil tugas milik pengguna dengan opsi filter status ('all', 'active', 'completed'):
 * 1) Tugas aktif lebih dahulu (is_completed ASC)
 * 2) Tugas terbaru lebih dahulu dalam tiap kelompok (created_at DESC, id DESC)
 *
 * @return array<int, array<string, mixed>>
 */
function getTasksByUser(PDO $pdo, int $userId, string $statusFilter = 'all'): array
{
    if ($userId <= 0) {
        return [];
    }

    $filter = normalizeStatusFilter($statusFilter);
    $statusClause = '';
    if ($filter === 'active') {
        $statusClause = ' AND t.is_completed = 0';
    } elseif ($filter === 'completed') {
        $statusClause = ' AND t.is_completed = 1';
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.user_id, t.category_id, c.name AS category_name,
                    t.title, t.description, t.is_completed, t.sort_order,
                    t.due_at, t.completed_at, t.created_at, t.updated_at
             FROM tasks t
             LEFT JOIN categories c ON c.id = t.category_id AND c.user_id = t.user_id
             WHERE t.user_id = :user_id' . $statusClause . '
             ORDER BY t.is_completed ASC, t.created_at DESC, t.id DESC'
        );
        $stmt->execute([':user_id' => $userId]);

        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Get tasks error: ' . $e->getMessage());
        throw new RuntimeException('Gagal mengambil daftar tugas.', 0, $e);
    }
}

/**
 * Mengambil satu tugas berdasarkan ID dan kepemilikan user_id.
 *
 * @return ?array<string, mixed>
 */
function getTaskByIdForUser(PDO $pdo, int $userId, int $taskId): ?array
{
    if ($userId <= 0 || $taskId <= 0) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.user_id, t.category_id, c.name AS category_name,
                    t.title, t.description, t.is_completed, t.sort_order,
                    t.due_at, t.completed_at, t.created_at, t.updated_at
             FROM tasks t
             LEFT JOIN categories c ON c.id = t.category_id AND c.user_id = t.user_id
             WHERE t.id = :id AND t.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => $taskId,
            ':user_id' => $userId,
        ]);

        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    } catch (PDOException $e) {
        error_log('Get task detail error: ' . $e->getMessage());
        throw new RuntimeException('Gagal mengambil detail tugas.', 0, $e);
    }
}

/**
 * Memperbarui judul, deskripsi, kategori, dan deadline tugas milik pengguna.
 *
 * @return array{success: bool, message: string}
 */
function updateTask(
    PDO $pdo,
    int $userId,
    int $taskId,
    string $title,
    ?string $description = null,
    ?int $categoryId = null,
    ?string $dueAtInput = null,
    string $userTimezone = 'Asia/Jakarta'
): array {
    if ($userId <= 0 || $taskId <= 0) {
        return [
            'success' => false,
            'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    $validation = validateTaskInput($title, $description);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    if ($categoryId !== null && !userOwnsCategory($pdo, $userId, $categoryId)) {
        return [
            'success' => false,
            'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    $dueValidation = parseUserDueAt($dueAtInput, $userTimezone);
    if (!$dueValidation['valid']) {
        return [
            'success' => false,
            'message' => $dueValidation['message'],
        ];
    }

    try {
        if (getTaskByIdForUser($pdo, $userId, $taskId) === null) {
            return [
                'success' => false,
                'message' => 'Tugas tidak ditemukan atau tidak dapat diakses.',
            ];
        }

        $stmt = $pdo->prepare(
            'UPDATE tasks
             SET title = :title,
                 description = :description,
                 category_id = :category_id,
                 due_at = :due_at,
                 updated_at = :updated_at
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':title' => $validation['title'],
            ':description' => $validation['description'],
            ':category_id' => $categoryId,
            ':due_at' => $dueValidation['due_at'],
            ':updated_at' => nowDateTime(),
            ':id' => $taskId,
            ':user_id' => $userId,
        ]);

        return [
            'success' => true,
            'message' => 'Tugas berhasil diperbarui.',
        ];
    } catch (PDOException $e) {
        error_log('Update task error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal memperbarui tugas. Silakan coba lagi.',
        ];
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
