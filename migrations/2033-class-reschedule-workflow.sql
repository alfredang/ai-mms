-- Class Reschedule workflow (user request 2026-12-20): a reschedule is carried out by the system and
-- recorded on its mmd_reschedule_lead row (learner name, email, course title, course code, original
-- start date, new start date, status). New columns: what happened (result_note), the Google Calendar
-- work left for the every-minute job (gcal_cleanup, JSON), the LMS tries of a WSQ request
-- (lms_attempts) and when the reschedule was done (completed_at). Runs on SG, MY and GH: the table
-- exists on every site (migration 253). Status values: new, pending, success, failed, closed
-- (confirmed = approved by hand before this workflow).

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_reschedule_lead' AND COLUMN_NAME = 'result_note');
SET @s := IF(@c = 0, 'ALTER TABLE `mmd_reschedule_lead` ADD COLUMN `result_note` VARCHAR(500) NOT NULL DEFAULT ''''', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_reschedule_lead' AND COLUMN_NAME = 'gcal_cleanup');
SET @s := IF(@c = 0, 'ALTER TABLE `mmd_reschedule_lead` ADD COLUMN `gcal_cleanup` TEXT NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_reschedule_lead' AND COLUMN_NAME = 'lms_attempts');
SET @s := IF(@c = 0, 'ALTER TABLE `mmd_reschedule_lead` ADD COLUMN `lms_attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_reschedule_lead' AND COLUMN_NAME = 'completed_at');
SET @s := IF(@c = 0, 'ALTER TABLE `mmd_reschedule_lead` ADD COLUMN `completed_at` DATETIME NULL', 'DO 0');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- The confirmation the learner gets once the reschedule is done (Cc the Finance and Operations teams).
-- Plain wording for every site: no funding words, the site's own name.
INSERT INTO `core_email_template`
    (`template_code`, `template_text`, `template_type`, `template_subject`, `added_at`, `modified_at`)
SELECT 'Class Reschedule Confirmation',
'<div style="font-family:Arial,Helvetica,sans-serif;color:#0f172a;font-size:15px;line-height:1.6;max-width:600px;">
<p style="margin:0 0 14px;">Dear {{var learner_name}},</p>
<p style="margin:0 0 14px;">Your class has been rescheduled. Here are the details.</p>
<table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 16px;">
<tr><td style="padding:8px 0;width:190px;color:#64748b;border-bottom:1px solid #eef2f7;">Course</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_title}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Course code</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_code}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Original start date</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var original_date}}</td></tr>
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">New start date</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;"><strong>{{var new_date}}</strong></td></tr>
</table>
<p style="margin:0 0 14px;">You do not need to do anything else. The class details will be emailed to you before the new start date.</p>
<p style="margin:0 0 14px;">If this is not what you asked for, reply to this email and we will help.</p>
<p style="margin:0;">{{var store_name}}</p>
</div>',
       2, 'Your class has been rescheduled: {{var course_title}}', NOW(), NOW()
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM `core_email_template` WHERE `template_code` = 'Class Reschedule Confirmation');
