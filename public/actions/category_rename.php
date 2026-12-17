<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/categories.php');

$rawId = $_POST['category_id'] ?? '';
$categoryId = (is_scalar($rawId) && ctype_digit((string) $rawId)) ? (int) $rawId : 0;
$name = (string) ($_POST['name'] ?? '');

try {
    $pdo = getPdoConnection($config);
    $result = renameCategory($pdo, $userId, $categoryId, $name);
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Category rename action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat memperbarui kategori. Silakan coba lagi.');
}

redirectTo('/pages/categories.php');
