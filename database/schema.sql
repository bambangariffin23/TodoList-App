-- ============================================================================
-- To-Do List Web App — Skema Database Lengkap (MVP + Phase 2)
-- Acuan: docs/ERD_ToDo_List_Web_App.md (Versi 1.0)
-- Target: MySQL / MariaDB (InnoDB, utf8mb4)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabel `users` (MVP)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username` VARCHAR(50) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `uq_users_username` UNIQUE (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel `categories` (Phase 2)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `uq_categories_user_name` UNIQUE (`user_id`, `name`),
    CONSTRAINT `uq_categories_user_id` UNIQUE (`user_id`, `id`),
    CONSTRAINT `fk_categories_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel `tasks` (MVP + kolom Phase 2: category_id, due_at)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tasks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `category_id` BIGINT UNSIGNED NULL,
    `title` VARCHAR(150) NOT NULL,
    `description` TEXT NULL,
    `is_completed` BOOLEAN NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `due_at` DATETIME NULL,
    `completed_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `uq_tasks_user_id` UNIQUE (`user_id`, `id`),
    CONSTRAINT `fk_tasks_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_tasks_user_category`
        FOREIGN KEY (`user_id`, `category_id`) REFERENCES `categories` (`user_id`, `id`)
        ON DELETE RESTRICT,
    INDEX `idx_tasks_user_completed_created` (`user_id`, `is_completed`, `created_at`),
    INDEX `idx_tasks_user_due_completed` (`user_id`, `due_at`, `is_completed`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel `user_settings` (Phase 2)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_settings` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `telegram_chat_id` VARCHAR(64) NULL,
    `telegram_enabled` BOOLEAN NOT NULL DEFAULT 0,
    `reminder_enabled` BOOLEAN NOT NULL DEFAULT 1,
    `timezone` VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `uq_user_settings_user` UNIQUE (`user_id`),
    CONSTRAINT `fk_user_settings_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel `notification_logs` (Phase 2)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `task_id` BIGINT UNSIGNED NULL,
    `channel` VARCHAR(20) NOT NULL,
    `event_type` VARCHAR(40) NOT NULL,
    `status` VARCHAR(20) NOT NULL,
    `message` TEXT NULL,
    `error_message` TEXT NULL,
    `sent_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `fk_notification_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_notification_logs_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE SET NULL,
    INDEX `idx_notification_logs_user_created` (`user_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel `notification_deliveries` (Phase 2)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notification_deliveries` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `task_id` BIGINT UNSIGNED NOT NULL,
    `channel` VARCHAR(20) NOT NULL,
    `event_type` VARCHAR(40) NOT NULL,
    `occurrence_key` VARCHAR(120) NOT NULL,
    `status` VARCHAR(20) NOT NULL,
    `attempt_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_attempt_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `uq_notification_deliveries_key` UNIQUE (`user_id`, `channel`, `occurrence_key`),
    CONSTRAINT `fk_notification_deliveries_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE,
    CONSTRAINT `fk_notification_deliveries_task`
        FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
