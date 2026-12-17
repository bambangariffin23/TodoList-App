<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/src/helpers/common.php';
require_once dirname(__DIR__, 2) . '/src/database/connection.php';
require_once dirname(__DIR__, 2) . '/src/auth/settings_service.php';
require_once dirname(__DIR__, 2) . '/src/notifications/reminder_service.php';
require_once dirname(__DIR__, 2) . '/src/notifications/telegram_service.php';

$config = loadAppConfig();
if (($config['app']['debug'] ?? false) === false) {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST' && $method !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$configuredSecret = trim((string) ($config['telegram']['scheduler_secret'] ?? ''));
if ($configuredSecret === '') {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Scheduler secret not configured']);
    exit;
}

// Secret wajib dikirim lewat HTTP header (X-Scheduler-Secret atau Authorization: Bearer ...)
$providedSecret = '';
if (!empty($_SERVER['HTTP_X_SCHEDULER_SECRET'])) {
    $providedSecret = trim((string) $_SERVER['HTTP_X_SCHEDULER_SECRET']);
} elseif (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
    $authHeader = trim((string) $_SERVER['HTTP_AUTHORIZATION']);
    if (stripos($authHeader, 'Bearer ') === 0) {
        $providedSecret = trim(substr($authHeader, 7));
    }
}

if ($providedSecret === '' || !hash_equals($configuredSecret, $providedSecret)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden']);
    exit;
}

try {
    $pdo = getPdoConnection($config);
    $summary = runScheduledTelegramReminders($pdo, $config);

    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'summary' => $summary,
    ]);
} catch (Throwable $e) {
    error_log('Scheduler endpoint error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Internal server error']);
}
