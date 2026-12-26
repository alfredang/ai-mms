-- Agentic Workflows → Security → Data Sanitisation (user request 2026-12-26): a masked date of birth
-- keeps only its year. A DATE column cannot hold a bare year, so the date is cleared and the year is
-- kept beside it (MMD_WorkflowGuides_Model_DataSanitisation).
--
-- Schema only, no content: safe on every site (SG, MY, GH). The masking itself is the weekly job.

-- Older MMS databases have an all-zero TIMESTAMP default on the sales tables; MySQL revalidates it on
-- any ALTER and fails with 1067 under strict mode (same fix as migration 2024).
SET @mmd_dob_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), ',NO_ZERO_DATE,', ','), ',NO_ZERO_IN_DATE,', ','));

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_dob_year');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_dob_year SMALLINT UNSIGNED NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_user' AND COLUMN_NAME = 'dob_year');
SET @sql := IF(@has = 0, 'ALTER TABLE admin_user ADD COLUMN dob_year SMALLINT UNSIGNED NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET SESSION sql_mode = @mmd_dob_previous_sql_mode;
