-- Migration: 06_one_entry_per_phone_per_batch
-- Enforces one entry per mobile number per weekly draw batch.
-- Run the steps in order. Step 1 is a read-only preview; step 2 deletes.

-- 1) PREVIEW: duplicate groups (same batch + same last 9 digits).
SELECT batch_id, RIGHT(REPLACE(phone, ' ', ''), 9) AS phone_key, COUNT(*) AS entries
FROM bonanza_entries
GROUP BY batch_id, phone_key
HAVING entries > 1
ORDER BY entries DESC;

-- 2) CLEAN UP: keep one row per group (a recorded winner if there is one, otherwise the
--    earliest entry) and delete the rest. Back up bonanza_entries before running.
DELETE e FROM bonanza_entries e
JOIN (
    SELECT batch_id,
           RIGHT(REPLACE(phone, ' ', ''), 9) AS phone_key,
           COALESCE(MIN(CASE WHEN is_winner = 1 THEN id END), MIN(id)) AS keep_id
    FROM bonanza_entries
    GROUP BY batch_id, phone_key
) d ON d.batch_id = e.batch_id
   AND d.phone_key = RIGHT(REPLACE(e.phone, ' ', ''), 9)
WHERE e.id <> d.keep_id;

-- 3) ENFORCE: database-level guard so simultaneous submissions can't create duplicates.
ALTER TABLE `bonanza_entries`
    ADD COLUMN `phone_key` CHAR(9) AS (RIGHT(REPLACE(`phone`, ' ', ''), 9)) STORED,
    ADD UNIQUE KEY `uniq_batch_phone` (`batch_id`, `phone_key`);
