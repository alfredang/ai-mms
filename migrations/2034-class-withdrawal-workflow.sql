-- Class Withdrawal workflow (user request 2026-12-21): a withdrawal sent on the Withdrawal Form
-- (/refund-request.html) is carried out by the system and recorded on its mmd_refund_lead row.
-- New columns: the class (run_id, class_ref, is_wsq, course_start_date, course_end_date), what the
-- order says (order_amount = this learner's share, order_paid = paid on record, payment_method),
-- what happened (result_note), the Google Calendar work left for the every-minute job (gcal_cleanup,
-- JSON), the LMS tries of a WSQ request (lms_status, lms_response, lms_attempts) and when the
-- withdrawal was done (completed_at). Runs on SG, MY and GH (the table is migration 251's).
-- Status values: new, pending, success, failed, closed (reviewed = handled by hand before this workflow).

SET @t := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead');

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'run_id');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `run_id` VARCHAR(64) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'class_ref');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `class_ref` VARCHAR(64) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'is_wsq');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `is_wsq` TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'course_start_date');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `course_start_date` VARCHAR(64) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'course_end_date');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `course_end_date` VARCHAR(64) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'order_amount');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `order_amount` VARCHAR(32) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'order_paid');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `order_paid` VARCHAR(32) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'payment_method');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `payment_method` VARCHAR(128) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'result_note');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `result_note` VARCHAR(500) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'gcal_cleanup');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `gcal_cleanup` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'lms_status');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `lms_status` VARCHAR(32) NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'lms_response');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `lms_response` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'lms_attempts');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `lms_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_refund_lead' AND COLUMN_NAME = 'completed_at');
SET @s := IF(@t = 1 AND @c = 0, 'ALTER TABLE `mmd_refund_lead` ADD COLUMN `completed_at` DATETIME NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The code the learner proves their email with on the Withdrawal Form. Plain wording for every site.
INSERT INTO `core_email_template`
    (`template_code`, `template_text`, `template_type`, `template_subject`, `added_at`, `modified_at`)
SELECT 'Class Withdrawal Verification Code (OTP)',
'<p style="font-family:sans-serif;color:#374151;margin:0 0 12px;">Hi,</p>
<p style="font-family:sans-serif;color:#374151;margin:0 0 16px;">Your verification code for the <strong>Withdrawal Form</strong> is:</p>
<p style="font-family:monospace;font-size:2rem;letter-spacing:0.4rem;font-weight:bold;color:#0d9488;margin:0 0 16px;">{{var code}}</p>
<p style="font-family:sans-serif;color:#374151;margin:0 0 8px;">This code expires in <strong>15 minutes</strong>.</p>
<p style="font-family:sans-serif;color:#6b7280;font-size:0.85rem;margin:0;">If you did not request this, you can safely ignore this email.</p>',
       2, 'Your Withdrawal Form verification code', NOW(), NOW()
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `core_email_template` WHERE `template_code` = 'Class Withdrawal Verification Code (OTP)');

-- The confirmation the learner gets once they are off the class. No funding words, the site's own name.
INSERT INTO `core_email_template`
    (`template_code`, `template_text`, `template_type`, `template_subject`, `added_at`, `modified_at`)
SELECT 'Class Withdrawal Confirmation',
'<div style="font-family:Arial,Helvetica,sans-serif;color:#0f172a;font-size:15px;line-height:1.6;max-width:600px;">
<p style="margin:0 0 14px;">Dear {{var learner_name}},</p>
<p style="margin:0 0 14px;">You have been withdrawn from the class below, as you asked.</p>
<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 16px;">
<tr><td style="padding:8px 0;width:190px;color:#64748b;border-bottom:1px solid #eef2f7;">Course</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_title}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Course code</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_code}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Class date</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var class_date}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Refund requested</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var refund_text}}</td></tr>
</table>
<p style="margin:0 0 14px;">Our Finance team will check your payment and reply to you about any refund within 7 working days.</p>
<p style="margin:0 0 14px;">If this is not what you asked for, reply to this email and we will help.</p>
<p style="margin:0;">{{var store_name}}</p>
</div>',
       2, 'You have been withdrawn from: {{var course_title}}', NOW(), NOW()
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `core_email_template` WHERE `template_code` = 'Class Withdrawal Confirmation');
