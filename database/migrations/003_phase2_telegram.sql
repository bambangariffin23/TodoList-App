-- ============================================================================
-- To-Do List Web App — Migrasi Database Phase 2 (Telegram, Logs, Idempotensi)
-- Acuan: docs/ERD_ToDo_List_Web_App.md (Versi 1.0)
-- Target: MySQL / MariaDB (InnoDB, utf8mb4)
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabel `notification_logs` (Phase 2)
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
-- 2. Tabel `notification_deliveries` (Phase 2)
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
