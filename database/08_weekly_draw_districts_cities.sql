-- Migration: 08_weekly_draw_districts_cities
-- A weekly draw can now be limited by any mix of dealers, districts and cities
-- (each stored as a JSON array; categories combine with AND, values inside one category with OR).
-- Plain ADD COLUMN (no IF NOT EXISTS) so it runs on older MySQL versions.
-- If it reports "Duplicate column name", the columns already exist and nothing more is needed.

ALTER TABLE `weekly_draws`
    ADD COLUMN `districts` TEXT NULL,
    ADD COLUMN `cities`    TEXT NULL;
