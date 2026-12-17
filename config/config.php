<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

/**
 * Memuat konfigurasi aplikasi dari environment variables (Docker/lokal)
 * serta fallback opsional config/local.php untuk shared hosting (InfinityFree).
 */
function loadAppConfig(?string $basePath = null): array
{
    $rootPath = $basePath ?? dirname(__DIR__);
    loadEnvFile($rootPath . '/.env');

    $config = [
        'app' => [
            'name' => (string) envValue('APP_NAME', 'To-Do List Web App'),
            'env' => (string) envValue('APP_ENV', 'production'),
            'debug' => envBool('APP_DEBUG', false),
            'timezone' => (string) envValue('APP_TIMEZONE', 'Asia/Jakarta'),
            'allow_registration' => envBool('APP_ALLOW_REGISTRATION', true),
            'base_url' => rtrim((string) envValue('APP_BASE_URL', ''), '/'),
        ],
        'db' => [
            'host' => (string) envValue('DB_HOST', '127.0.0.1'),
            'port' => (int) envValue('DB_PORT', 3306),
            'name' => (string) envValue('DB_NAME', 'todolist_app'),
            'user' => (string) envValue('DB_USER', ''),
            'pass' => (string) envValue('DB_PASS', ''),
            'charset' => (string) envValue('DB_CHARSET', 'utf8mb4'),
        ],
        'session' => [
            'name' => (string) envValue('SESSION_NAME', 'todolist_sess'),
            'lifetime' => max(300, (int) envValue('SESSION_LIFETIME', 7200)),
            'samesite' => 'Lax',
        ],
        'telegram' => [
            'bot_token' => trim((string) envValue('TELEGRAM_BOT_TOKEN', '')),
            'scheduler_secret' => trim((string) envValue('SCHEDULER_SECRET', '')),
            'max_retry_attempts' => 3,
        ],
    ];

    $localConfigPath = $rootPath . '/config/local.php';
    if (is_file($localConfigPath) && is_readable($localConfigPath)) {
        $overrides = require $localConfigPath;
        if (is_array($overrides)) {
            $config = array_replace_recursive($config, $overrides);
        }
    }

    date_default_timezone_set($config['app']['timezone']);

    return $config;
}
