<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/dashboard.php');

$rawId = $_POST['task_id'] ?? '';
$taskId = (is_scalar($rawId) && ctype_digit((string) $rawId)) ? (int) $rawId : 0;
if ($taskId <= 0) {
    setFlash('error', 'Tugas tidak ditemukan.');
    redirectTo('/pages/dashboard.php');
}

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
    $result = updateTask($pdo, $userId, $taskId, $title, $description, $categoryId, $dueAtInput, $userTimezone);

    if ($result['success']) {
        setFlash('success', $result['message']);
        redirectTo('/pages/dashboard.php');
    }

    setFlash('error', $result['message']);
    redirectTo('/pages/task_edit.php?id=' . $taskId);
} catch (Throwable $e) {
    error_log('Task update action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat memperbarui tugas.');
    redirectTo('/pages/task_edit.php?id=' . $taskId);
}
