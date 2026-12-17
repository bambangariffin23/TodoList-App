<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

/**
 * Membuat instance PDO in-memory SQLite dengan skema tabel `users` identik ERD MVP
 * untuk pengujian integrasi tanpa bergantung pada server MySQL eksternal.
 */
function createTestPdo(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec(
        'CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        )'
    );

    $pdo->exec(
        'CREATE TABLE categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            name VARCHAR(80) NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (user_id, name),
            UNIQUE (user_id, id),
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            category_id INTEGER NULL,
            title VARCHAR(150) NOT NULL,
            description TEXT NULL,
            is_completed INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            due_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (user_id, id),
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            FOREIGN KEY (user_id, category_id) REFERENCES categories (user_id, id) ON DELETE RESTRICT
        )'
    );

    $pdo->exec(
        'CREATE TABLE user_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL UNIQUE,
            telegram_chat_id VARCHAR(64) NULL,
            telegram_enabled INTEGER NOT NULL DEFAULT 0,
            reminder_enabled INTEGER NOT NULL DEFAULT 1,
            timezone VARCHAR(64) NOT NULL DEFAULT \'Asia/Jakarta\',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        )'
    );

    $pdo->exec(
        'CREATE TABLE notification_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            task_id INTEGER NULL,
            channel VARCHAR(20) NOT NULL,
            event_type VARCHAR(40) NOT NULL,
            status VARCHAR(20) NOT NULL,
            message TEXT NULL,
            error_message TEXT NULL,
            sent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE SET NULL
        )'
    );

    $pdo->exec(
        'CREATE TABLE notification_deliveries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            task_id INTEGER NOT NULL,
            channel VARCHAR(20) NOT NULL,
            event_type VARCHAR(40) NOT NULL,
            occurrence_key VARCHAR(120) NOT NULL,
            status VARCHAR(20) NOT NULL,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            last_attempt_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE (user_id, channel, occurrence_key),
            FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            FOREIGN KEY (task_id) REFERENCES tasks (id) ON DELETE CASCADE
        )'
    );

    return $pdo;
}

/**
 * Membuat konfigurasi uji standar.
 */
function createTestConfig(bool $allowRegistration = true): array
{
    return [
        'app' => [
            'name' => 'To-Do List Web App Test',
            'env' => 'testing',
            'debug' => true,
            'timezone' => 'Asia/Jakarta',
            'allow_registration' => $allowRegistration,
            'base_url' => 'http://127.0.0.1',
        ],
        'db' => [
            'host' => '127.0.0.1',
            'port' => 3306,
            'name' => 'test',
            'user' => 'test',
            'pass' => 'test',
            'charset' => 'utf8mb4',
        ],
        'session' => [
            'name' => 'todolist_test_sess',
            'lifetime' => 3600,
            'samesite' => 'Lax',
        ],
        'telegram' => [
            'bot_token' => '',
            'scheduler_secret' => '',
            'max_retry_attempts' => 3,
        ],
    ];
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Assertion failed: ' . $message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            'Assertion failed (%s): expected %s, got %s',
            $message,
            var_export($expected, true),
            var_export($actual, true)
        ));
    }
}

function runTestCase(string $name, callable $fn, array &$stats): void
{
    try {
        $fn();
        $stats['passed']++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $stats['failed']++;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
}
