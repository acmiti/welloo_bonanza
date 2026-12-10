-- Migration: 07_weekly_dealer_draws
-- Weekly dealer draws run by a "draw_manager" login. The admin configures the week (batches,
-- featured dealer, start time); the draw manager gets exactly one spin once the start time
-- arrives; only the admin can cancel a completed draw and re-open it. Every step is written
-- to draw_events. Times are Asia/Colombo (see config/db.php).

CREATE TABLE IF NOT EXISTS `weekly_draws` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `title`           VARCHAR(100) NOT NULL,
    `batch_ids`       VARCHAR(255) NOT NULL,
    `dealer_label`    VARCHAR(255) NOT NULL,
    `dealers`         TEXT NOT NULL,
    `scheduled_at`    DATETIME NOT NULL,
    `status`         ENUM('ready', 'completed', 'closed') NOT NULL DEFAULT 'ready',
    `winner_entry_id` INT NULL,
    `pool_entries`    INT NULL,
    `pool_hash`       CHAR(64) NULL,
    `redraw_count`    INT NOT NULL DEFAULT 0,
    `created_by`      INT NULL,
    `created_at`      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `drawn_by`        INT NULL,
    `drawn_at`        DATETIME NULL,
    KEY `idx_weekly_draws_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `draw_events` (
    `id`             INT AUTO_INCREMENT PRIMARY KEY,
    `weekly_draw_id` INT NOT NULL,
    `action`         VARCHAR(30) NOT NULL,
    `user_id`        INT NULL,
    `detail`         TEXT NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_draw_events_draw` (`weekly_draw_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
