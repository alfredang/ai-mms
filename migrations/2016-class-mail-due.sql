-- Late class emails at once (user rule 2026-12-18): when a non-WSQ class changes (a trainer
-- accepts at the last minute, a trainer is assigned by hand, a learner is added) within the
-- 7-day email window, mmd_class_changed marks the class here and the every-minute class
-- worker sends the Final Class Confirmation / Welcome to LMS emails it has not had yet, to
-- the learners and the trainer; the latest is 09:00 site time on the class's first day
-- (MMD_RoleManager_Model_ClassLearnerMail::processDue). The daily 10:00 run is unchanged.
--
-- Schema only, no content: safe on every site (SG, MY, GH).

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_runs' AND COLUMN_NAME = 'class_mail_due');
SET @sql := IF(@has = 0, 'ALTER TABLE course_runs ADD COLUMN class_mail_due TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
