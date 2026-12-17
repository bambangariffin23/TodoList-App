<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/dashboard.php');

$title = (string) ($_POST['title'] ?? '');
$description = isset($_POST['description']) ? (string) $_POST['description'] : null;

try {
    $pdo = getPdoConnection($config);
    $result = createTask($pdo, $userId, $title, $description);

    if ($result['success']) {
        consumeOldInput('title');
        consumeOldInput('description');
        setFlash('success', $result['message']);
    } else {
        setOldInput([
            'title' => trim($title),
            'description' => trim((string) ($description ?? '')),
        ]);
        setFlash('error', $result['message']);
    }
} catch (Throwable $e) {
    error_log('Task create action failure: ' . $e->getMessage());
    setOldInput([
        'title' => trim($title),
        'description' => trim((string) ($description ?? '')),
    ]);
    setFlash('error', 'Terjadi gangguan saat menyimpan tugas. Silakan coba lagi.');
}

redirectTo('/pages/dashboard.php');
