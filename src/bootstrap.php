<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/config.php';
require_once __DIR__ . '/helpers/common.php';
require_once __DIR__ . '/database/connection.php';
require_once __DIR__ . '/auth/session.php';
require_once __DIR__ . '/auth/csrf.php';
require_once __DIR__ . '/auth/middleware.php';
require_once __DIR__ . '/auth/auth_service.php';
require_once __DIR__ . '/auth/settings_service.php';
require_once __DIR__ . '/categories/category_service.php';
require_once __DIR__ . '/tasks/task_service.php';
require_once __DIR__ . '/notifications/reminder_service.php';
require_once __DIR__ . '/notifications/telegram_service.php';

/**
 * Inisialisasi aplikasi untuk web request (memuat konfigurasi dan memulai PHP session aman).
 */
function bootstrapApp(): array
{
    $config = loadAppConfig();

    if (($config['app']['debug'] ?? false) === false) {
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
    }

    startAppSession($config);
    return $config;
}
