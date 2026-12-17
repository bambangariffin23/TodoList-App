<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/categories.php');

$name = (string) ($_POST['name'] ?? '');

try {
    $pdo = getPdoConnection($config);
    $result = createCategory($pdo, $userId, $name);
    if ($result['success']) {
        consumeOldInput('category_name');
        setFlash('success', $result['message']);
    } else {
        setOldInput(['category_name' => trim($name)]);
        setFlash('error', $result['message']);
    }
} catch (Throwable $e) {
    error_log('Category create action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat menambahkan kategori. Silakan coba lagi.');
}

redirectTo('/pages/categories.php');
