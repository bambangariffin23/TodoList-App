<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/dashboard.php');

$title = (string) ($_POST['title'] ?? '');
$description = isset($_POST['description']) ? (string) $_POST['description'] : null;
$rawCategoryId = $_POST['category_id'] ?? '';
$categoryId = (is_scalar($rawCategoryId) && ctype_digit((string) $rawCategoryId) && (int) $rawCategoryId > 0)
    ? (int) $rawCategoryId
    : null;
$dueAtInput = isset($_POST['due_at']) ? (string) $_POST['due_at'] : null;

try {
    $pdo = getPdoConnection($config);
    $userTimezone = getUserTimezone($pdo, $userId);
    $result = createTask($pdo, $userId, $title, $description, $categoryId, $dueAtInput, $userTimezone);

    if ($result['success']) {
        consumeOldInput('title');
        consumeOldInput('description');
        consumeOldInput('due_at');
        if (isset($result['task_id'])) {
            notifyTaskActionViaTelegram($pdo, $config, $userId, (int) $result['task_id'], 'TASK_CREATED');
        }
        setFlash('success', $result['message']);
    } else {
        setOldInput([
            'title' => trim($title),
            'description' => trim((string) ($description ?? '')),
            'due_at' => trim((string) ($dueAtInput ?? '')),
        ]);
        setFlash('error', $result['message']);
    }
} catch (Throwable $e) {
    error_log('Task create action failure: ' . $e->getMessage());
    setOldInput([
        'title' => trim($title),
        'description' => trim((string) ($description ?? '')),
        'due_at' => trim((string) ($dueAtInput ?? '')),
    ]);
    setFlash('error', 'Terjadi gangguan saat menyimpan tugas. Silakan coba lagi.');
}

redirectTo('/pages/dashboard.php');
