-- SG checkout step 2, self-sponsored funded learner (user request 2026-12-20): "Will you use
-- SkillsFuture Credit?" (No by default). Kept on the quote, copied to the order (fieldset
-- sales_convert_quote in MMD_FundedPayment config.xml) and sent to the LMS as learner.usesSfc:
-- No lets the LMS enrol the learner on TPGateway at once (no SWDA Personal Form); Yes sends the
-- form for its SkillsFuture Credit claim step. NULL = asked before this question existed.
--
-- Schema only, no content: safe on every site (SG, MY, GH); MY/GH never fill these columns.

SET @mmd_sfc_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = TRIM(BOTH ',' FROM REPLACE(REPLACE(CONCAT(',', @@SESSION.sql_mode, ','), ',NO_ZERO_DATE,', ','), ',NO_ZERO_IN_DATE,', ','));

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_quote' AND COLUMN_NAME = 'mmd_learner_uses_sfc');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_quote ADD COLUMN mmd_learner_uses_sfc TINYINT(1) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_flat_order' AND COLUMN_NAME = 'mmd_learner_uses_sfc');
SET @sql := IF(@has = 0, 'ALTER TABLE sales_flat_order ADD COLUMN mmd_learner_uses_sfc TINYINT(1) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET SESSION sql_mode = @mmd_sfc_previous_sql_mode;
