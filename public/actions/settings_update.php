<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/settings.php');

$timezone = (string) ($_POST['timezone'] ?? 'Asia/Jakarta');
$telegramChatId = isset($_POST['telegram_chat_id']) ? (string) $_POST['telegram_chat_id'] : null;
$telegramEnabled = isset($_POST['telegram_enabled']) && $_POST['telegram_enabled'] === '1';

try {
    $pdo = getPdoConnection($config);
    $result = updateUserSettings($pdo, $userId, $timezone, $telegramChatId, $telegramEnabled, true);
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Settings update action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat menyimpan pengaturan.');
}

redirectTo('/pages/settings.php');
