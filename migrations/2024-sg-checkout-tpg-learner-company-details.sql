-- SG checkout: learner and company details for TPG enrolment and the grant application
-- (user request 2026-12-19). Step 2 of the SG checkout asks, by cart (MMD_FundedPayment_Helper_Registration):
--   funded (TGS-) self-sponsored    -> learner NRIC/FIN, date of birth, nationality, highest education
--   funded (TGS-) company-sponsored -> company name (billing company) and UEN
-- Stored on the quote and copied to the order (the order is the registration; fieldset
-- sales_convert_quote in MMD_FundedPayment config.xml), then sent to the LMS with the order.
--
-- Schema only, no content: safe on every site (SG, MY, GH); MY/GH never fill these columns.

-- Older MMS databases have an all-zero TIMESTAMP default on these tables (updated_at); MySQL
-- revalidates it on any ALTER and fails with 1067 under strict mode (same fix as the calendar
-- booking index migration).
SET @mmd_tpg_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), ',NO_ZERO_DATE,', ','), ',NO_ZERO_IN_DATE,', ','));

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_learner_nric');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_learner_nric VARCHAR(16) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_learner_dob');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_learner_dob DATE NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_learner_nationality');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_learner_nationality VARCHAR(32) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_learner_education');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_learner_education VARCHAR(64) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_company_uen');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_company_uen VARCHAR(16) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_nric');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_nric VARCHAR(16) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_dob');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_dob DATE NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_nationality');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_nationality VARCHAR(32) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_education');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_education VARCHAR(64) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_company_uen');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_company_uen VARCHAR(16) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET SESSION sql_mode = @mmd_tpg_previous_sql_mode;
