<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/categories.php');

$rawId = $_POST['category_id'] ?? '';
$categoryId = (is_scalar($rawId) && ctype_digit((string) $rawId)) ? (int) $rawId : 0;

try {
    $pdo = getPdoConnection($config);
    $result = deleteCategory($pdo, $userId, $categoryId);
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Category delete action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat menghapus kategori. Silakan coba lagi.');
}

redirectTo('/pages/categories.php');
