<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/settings.php');

$timezone = (string) ($_POST['timezone'] ?? '');

try {
    $pdo = getPdoConnection($config);
    $result = updateUserTimezone($pdo, $userId, $timezone);
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Settings update action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat menyimpan pengaturan.');
}

redirectTo('/pages/settings.php');
