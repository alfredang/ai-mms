-- 2030: Candidate Appeal Form (MMD_Appeal; user request 2026-12-20: an internal form, never a Google Form,
--       on SG, MY and GH). The form (template mmd_appeal/form.phtml, also shown on SG's category page
--       assessment-appeal-form.html) is now also the page /appeal/ on every site, asks the old Google Form's
--       time of assessment and assessor name too, and each appeal is sent to the LMS (ai-lms-tms
--       POST /api/external/assessment-appeal).
--   * mmd_appeal_lead (migration 245/272) gains assessment_time, assessor_name and the LMS columns.
--     lms_status: '' (older appeals, never sent) | pending | sent | failed (retried hourly) | off (no LMS
--     connection on this site). Guarded column adds, no-op when the table or the column is missing/present.
--     Structure only, so it runs on every site.
SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mmd_appeal_lead');

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mmd_appeal_lead' AND COLUMN_NAME='assessment_time');
SET @s := IF(@t=1 AND @c=0, 'ALTER TABLE `mmd_appeal_lead` ADD COLUMN `assessment_time` VARCHAR(8) NOT NULL DEFAULT '''' AFTER `assessment_date`', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mmd_appeal_lead' AND COLUMN_NAME='assessor_name');
SET @s := IF(@t=1 AND @c=0, 'ALTER TABLE `mmd_appeal_lead` ADD COLUMN `assessor_name` VARCHAR(255) NOT NULL DEFAULT '''' AFTER `assessment_time`', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mmd_appeal_lead' AND COLUMN_NAME='lms_status');
SET @s := IF(@t=1 AND @c=0, 'ALTER TABLE `mmd_appeal_lead` ADD COLUMN `lms_status` VARCHAR(16) NOT NULL DEFAULT '''', ADD COLUMN `lms_appeal_id` VARCHAR(64) NOT NULL DEFAULT '''', ADD COLUMN `lms_error` VARCHAR(255) NOT NULL DEFAULT '''', ADD COLUMN `lms_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0, ADD KEY `IDX_APPEAL_LMS_STATUS` (`lms_status`)', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
