-- Class WhatsApp group: the invite link (https://chat.whatsapp.com/<code>) of ONE class's
-- WhatsApp group, set by the class's trainer on the class page (WhatsApp Group card,
-- MMD_Attendance_Helper_Whatsapp). Learners see it on their class page; the check-in form
-- offers it after a check-in to the class's first session (Day 1), and the Take Attendance
-- QR shows its QR beside the check-in QR during that session. Port of ai-lms-tms
-- course_run.whatsapp_group_link.
--
-- Schema only, no content: safe on every site. Self-healing via INFORMATION_SCHEMA +
-- PREPARE (same pattern as 1829); the no-op branch is 'DO 0'.

SET @has := (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'course_runs'
               AND COLUMN_NAME = 'whatsapp_group_link');
SET @sql := IF(@has = 0,
    'ALTER TABLE course_runs ADD COLUMN `whatsapp_group_link` VARCHAR(255) NULL DEFAULT NULL AFTER `virtual_link`',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
