-- ============================================================
-- alter_pickups_category_to_varchar.sql
-- Notun Alo — Recycling Platform
-- ============================================================
-- PURPOSE : Migrate `pickups.category` from ENUM('Paper','Plastic','Metal')
--           to VARCHAR(50) so the app can accept extended categories:
--           Glass, E-waste, Organic, Textile, Rubber, Wood, etc.
--
-- IDEMPOTENT : Safe to re-run. Each operation checks the current
--              column definition before making any change.
--
-- PREREQUISITES : Database `notun_alo` must already exist and the
--                 `pickups` table must have been created.
--
-- USAGE (CLI) :
--   mysql -u root -p notun_alo < database/alter_pickups_category_to_varchar.sql
-- ============================================================

USE `notun_alo`;

-- ────────────────────────────────────────────────────────────
-- STEP 1 : Clear legacy empty-string category rows BEFORE the
--          NOT NULL VARCHAR conversion.  The old ENUM allowed ''
--          only because the row used task_type='delivery' and
--          bypassed the enum check on some MariaDB versions.
--          Set them to a safe default so the NOT NULL constraint
--          is not violated after the column change.
-- ────────────────────────────────────────────────────────────
UPDATE `pickups`
SET `category` = 'Other'
WHERE `category` = '' OR `category` IS NULL;

-- ────────────────────────────────────────────────────────────
-- STEP 2 : Widen category to VARCHAR(50) if it is still an ENUM.
--          Uses a stored procedure so we can check the current
--          column type before issuing the ALTER (true idempotency).
-- ────────────────────────────────────────────────────────────
DROP PROCEDURE IF EXISTS _migrate_category;

DELIMITER $$
CREATE PROCEDURE _migrate_category()
BEGIN
    DECLARE colType VARCHAR(200);

    SELECT COLUMN_TYPE
    INTO   colType
    FROM   information_schema.COLUMNS
    WHERE  TABLE_SCHEMA = DATABASE()
      AND  TABLE_NAME   = 'pickups'
      AND  COLUMN_NAME  = 'category'
    LIMIT 1;

    -- Only ALTER if the column is still an ENUM
    IF colType IS NOT NULL AND colType LIKE 'enum(%' THEN
        ALTER TABLE `pickups`
            MODIFY `category` VARCHAR(50) NOT NULL
            COMMENT 'Extended recycling category (Paper, Plastic, Metal, Glass, E-waste, etc.)';
    END IF;
END$$
DELIMITER ;

CALL _migrate_category();
DROP PROCEDURE IF EXISTS _migrate_category;

-- ────────────────────────────────────────────────────────────
-- STEP 3 : Add `subcategory` column if it does not exist.
--          Required by clean_merged_notun_alo.sql schema and
--          the environmental-impact calculation queries.
-- ────────────────────────────────────────────────────────────
DROP PROCEDURE IF EXISTS _add_subcategory;

DELIMITER $$
CREATE PROCEDURE _add_subcategory()
BEGIN
    DECLARE colExists INT DEFAULT 0;

    SELECT COUNT(*)
    INTO   colExists
    FROM   information_schema.COLUMNS
    WHERE  TABLE_SCHEMA = DATABASE()
      AND  TABLE_NAME   = 'pickups'
      AND  COLUMN_NAME  = 'subcategory';

    IF colExists = 0 THEN
        ALTER TABLE `pickups`
            ADD COLUMN `subcategory` VARCHAR(100) DEFAULT NULL
            COMMENT 'Specific material type (e.g. PET #1 bottles, Aluminium cans)'
            AFTER `category`;
    END IF;
END$$
DELIMITER ;

CALL _add_subcategory();
DROP PROCEDURE IF EXISTS _add_subcategory;

-- ────────────────────────────────────────────────────────────
-- STEP 4 : Add `updated_at` column if it does not exist.
--          Required by migrations_ai.sql's agency_stats VIEW
--          which calculates average completion time via
--          TIMESTAMPDIFF(HOUR, created_at, updated_at).
-- ────────────────────────────────────────────────────────────
DROP PROCEDURE IF EXISTS _add_updated_at;

DELIMITER $$
CREATE PROCEDURE _add_updated_at()
BEGIN
    DECLARE colExists INT DEFAULT 0;

    SELECT COUNT(*)
    INTO   colExists
    FROM   information_schema.COLUMNS
    WHERE  TABLE_SCHEMA = DATABASE()
      AND  TABLE_NAME   = 'pickups'
      AND  COLUMN_NAME  = 'updated_at';

    IF colExists = 0 THEN
        ALTER TABLE `pickups`
            ADD COLUMN `updated_at` TIMESTAMP NULL DEFAULT NULL
            ON UPDATE CURRENT_TIMESTAMP
            COMMENT 'Last status change timestamp';

        -- Backfill: completed pickups get schedule_date 12:00 as proxy
        UPDATE `pickups`
        SET    `updated_at` = TIMESTAMP(`schedule_date`, '12:00:00')
        WHERE  `status` = 'completed'
          AND  `updated_at` IS NULL;
    END IF;
END$$
DELIMITER ;

CALL _add_updated_at();
DROP PROCEDURE IF EXISTS _add_updated_at;

-- ────────────────────────────────────────────────────────────
-- Done. Final pickups table columns after this migration:
--   id, user_id, agency_id, category (VARCHAR 50),
--   subcategory (VARCHAR 100), estimated_weight, status,
--   schedule_date, created_at, task_type, updated_at
-- ────────────────────────────────────────────────────────────
SELECT 'alter_pickups_category_to_varchar.sql applied successfully.' AS migration_status;
