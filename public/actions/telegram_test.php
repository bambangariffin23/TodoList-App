<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

$config = bootstrapApp();
$userId = requireAuth('/pages/login.php');
requirePostWithCsrf('/pages/settings.php');

try {
    $pdo = getPdoConnection($config);
    $result = sendTelegramTestMessage($pdo, $config, $userId);
    setFlash($result['success'] ? 'success' : 'error', $result['message']);
} catch (Throwable $e) {
    error_log('Telegram test action failure: ' . $e->getMessage());
    setFlash('error', 'Terjadi gangguan saat mengirim pesan uji Telegram.');
}

redirectTo('/pages/settings.php');
