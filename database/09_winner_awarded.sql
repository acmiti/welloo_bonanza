-- Migration: 09_winner_awarded
-- Lets the draw manager tick a winner as awarded once they have been located and given the prize.
-- Plain ADD COLUMN (no IF NOT EXISTS) so it runs on older MySQL versions.
-- If it reports "Duplicate column name", the columns already exist and nothing more is needed.

ALTER TABLE `bonanza_entries`
    ADD COLUMN `awarded`    TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN `awarded_at` DATETIME NULL,
    ADD COLUMN `awarded_by` INT NULL;
