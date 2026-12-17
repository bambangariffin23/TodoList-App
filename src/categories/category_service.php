<?php

declare(strict_types=1);

/**
 * Memvalidasi nama kategori di sisi server (wajib, maks. 80 karakter sesuai ERD).
 *
 * @return array{valid: bool, name: string, message: string}
 */
function validateCategoryName(string $name): array
{
    $cleanName = trim($name);
    if ($cleanName === '') {
        return [
            'valid' => false,
            'name' => '',
            'message' => 'Nama kategori wajib diisi.',
        ];
    }

    $len = function_exists('mb_strlen') ? mb_strlen($cleanName, 'UTF-8') : strlen($cleanName);
    if ($len > 80) {
        return [
            'valid' => false,
            'name' => $cleanName,
            'message' => 'Nama kategori maksimal 80 karakter.',
        ];
    }

    return [
        'valid' => true,
        'name' => $cleanName,
        'message' => '',
    ];
}

/**
 * Mengambil seluruh kategori milik pengguna yang sedang login.
 *
 * @return array<int, array<string, mixed>>
 */
function getCategoriesByUser(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, user_id, name, created_at, updated_at
             FROM categories
             WHERE user_id = :user_id
             ORDER BY name ASC, id ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('Get categories error: ' . $e->getMessage());
        throw new RuntimeException('Gagal mengambil daftar kategori.', 0, $e);
    }
}

/**
 * Memastikan kategori ada dan benar-benar dimiliki oleh pengguna tertentu.
 */
function userOwnsCategory(PDO $pdo, int $userId, int $categoryId): bool
{
    if ($userId <= 0 || $categoryId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = :id AND user_id = :user_id LIMIT 1');
    $stmt->execute([
        ':id' => $categoryId,
        ':user_id' => $userId,
    ]);

    return $stmt->fetch() !== false;
}

/**
 * Membuat kategori baru milik pengguna dengan validasi keunikan per user.
 *
 * @return array{success: bool, category_id?: int, message: string}
 */
function createCategory(PDO $pdo, int $userId, string $name): array
{
    if ($userId <= 0) {
        return [
            'success' => false,
            'message' => 'Pengguna tidak terautentikasi.',
        ];
    }

    $validation = validateCategoryName($name);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    $cleanName = $validation['name'];
    $now = nowDateTime();

    try {
        $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE user_id = :user_id AND name = :name LIMIT 1');
        $dupStmt->execute([':user_id' => $userId, ':name' => $cleanName]);
        if ($dupStmt->fetch() !== false) {
            return [
                'success' => false,
                'message' => 'Nama kategori sudah ada.',
            ];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO categories (user_id, name, created_at, updated_at)
             VALUES (:user_id, :name, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':name' => $cleanName,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return [
            'success' => true,
            'category_id' => (int) $pdo->lastInsertId(),
            'message' => 'Kategori berhasil ditambahkan.',
        ];
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return [
                'success' => false,
                'message' => 'Nama kategori sudah ada.',
            ];
        }

        error_log('Create category error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal menambahkan kategori. Silakan coba lagi.',
        ];
    }
}

/**
 * Mengubah nama kategori milik pengguna dengan validasi kepemilikan dan keunikan.
 *
 * @return array{success: bool, message: string}
 */
function renameCategory(PDO $pdo, int $userId, int $categoryId, string $newName): array
{
    if ($userId <= 0 || $categoryId <= 0) {
        return [
            'success' => false,
            'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    $validation = validateCategoryName($newName);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'message' => $validation['message'],
        ];
    }

    $cleanName = $validation['name'];

    try {
        if (!userOwnsCategory($pdo, $userId, $categoryId)) {
            return [
                'success' => false,
                'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
            ];
        }

        $dupStmt = $pdo->prepare(
            'SELECT id FROM categories WHERE user_id = :user_id AND name = :name AND id <> :id LIMIT 1'
        );
        $dupStmt->execute([
            ':user_id' => $userId,
            ':name' => $cleanName,
            ':id' => $categoryId,
        ]);
        if ($dupStmt->fetch() !== false) {
            return [
                'success' => false,
                'message' => 'Nama kategori sudah digunakan.',
            ];
        }

        $stmt = $pdo->prepare(
            'UPDATE categories SET name = :name, updated_at = :updated_at WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':name' => $cleanName,
            ':updated_at' => nowDateTime(),
            ':id' => $categoryId,
            ':user_id' => $userId,
        ]);

        return [
            'success' => true,
            'message' => 'Nama kategori berhasil diperbarui.',
        ];
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            return [
                'success' => false,
                'message' => 'Nama kategori sudah digunakan.',
            ];
        }

        error_log('Rename category error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal mengubah nama kategori. Silakan coba lagi.',
        ];
    }
}

/**
 * Menghapus kategori milik pengguna dalam transaksi:
 * tugas yang memakai kategori tersebut tetap dipertahankan dengan category_id = NULL.
 *
 * @return array{success: bool, message: string}
 */
function deleteCategory(PDO $pdo, int $userId, int $categoryId): array
{
    if ($userId <= 0 || $categoryId <= 0) {
        return [
            'success' => false,
            'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
        ];
    }

    try {
        if (!userOwnsCategory($pdo, $userId, $categoryId)) {
            return [
                'success' => false,
                'message' => 'Kategori tidak ditemukan atau tidak dapat diakses.',
            ];
        }

        $pdo->beginTransaction();

        $clearStmt = $pdo->prepare(
            'UPDATE tasks SET category_id = NULL, updated_at = :updated_at
             WHERE user_id = :user_id AND category_id = :category_id'
        );
        $clearStmt->execute([
            ':updated_at' => nowDateTime(),
            ':user_id' => $userId,
            ':category_id' => $categoryId,
        ]);

        $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = :id AND user_id = :user_id');
        $delStmt->execute([
            ':id' => $categoryId,
            ':user_id' => $userId,
        ]);

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Kategori berhasil dihapus.',
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Delete category error: ' . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Gagal menghapus kategori. Silakan coba lagi.',
        ];
    }
}
