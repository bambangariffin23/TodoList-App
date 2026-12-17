-- ============================================================================
-- To-Do List Web App — Migrasi Database Phase 2 (Core: Kategori, Deadline, Pengaturan)
-- Acuan: docs/ERD_ToDo_List_Web_App.md (Versi 1.0)
-- Target: MySQL / MariaDB (InnoDB, utf8mb4)
-- Catatan: Foreign key komposit (user_id, category_id) -> categories(user_id, id)
--          menggunakan ON DELETE RESTRICT agar kompatibel dengan MariaDB/MySQL
--          ketika tasks.user_id bersifat NOT NULL; pengosongan category_id ke NULL
--          dilakukan dalam transaksi aplikasi sebelum penghapusan kategori.
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabel `categories` (Phase 2)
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
-- 2. Tabel `user_settings` (Phase 2 — zona waktu & preferensi pengingat)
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
-- 3. Penambahan kolom & relasi Phase 2 pada tabel `tasks`
-- ----------------------------------------------------------------------------
ALTER TABLE `tasks`
    ADD COLUMN `category_id` BIGINT UNSIGNED NULL AFTER `user_id`,
    ADD COLUMN `due_at` DATETIME NULL AFTER `sort_order`,
    ADD INDEX `idx_tasks_user_due_completed` (`user_id`, `due_at`, `is_completed`),
    ADD CONSTRAINT `fk_tasks_user_category`
        FOREIGN KEY (`user_id`, `category_id`) REFERENCES `categories` (`user_id`, `id`)
        ON DELETE RESTRICT;
