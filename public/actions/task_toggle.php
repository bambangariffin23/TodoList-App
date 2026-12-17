<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/dashboard.php');

$rawId = $_POST['task_id'] ?? '';
$taskId = (is_scalar($rawId) && ctype_digit((string) $rawId)) ? (int) $rawId : 0;
$returnStatus = normalizeStatusFilter(isset($_POST['status']) ? (string) $_POST['status'] : 'all');

try {
    $pdo = getPdoConnection($config);
    $result = toggleTaskStatus($pdo, $userId, $taskId);
    if ($result['success'] && ((int) ($result['is_completed'] ?? 0)) === 1) {
        notifyTaskActionViaTelegram($pdo, $config, $userId, $taskId, 'TASK_COMPLETED');
    }
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Task toggle action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat memperbarui status tugas. Silakan coba lagi.');
}

redirectTo('/pages/dashboard.php?status=' . $returnStatus);
