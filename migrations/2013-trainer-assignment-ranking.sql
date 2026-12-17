-- Non-WSQ Trainer Assignment and Ranking, as in ai-lms-tms (user rules 2026-12-17). Runs on every site.
--  * An invitation with no reply expires on the Monday 10:00 run after its Thursday reminder
--    (status 'expired', reminded_at), and the next trainer is invited.
--  * A learner joining a class with no trainer marks the class (trainer_invite_due); the
--    every-minute class worker sends the invitation. trainer_invite_exhausted_at: the staff alert
--    "nobody left to invite" went out for this class (sent once).
--  * The course's approved trainers get a default trainer (one per course) and starred trainers.
--  * WhatsApp nudges for invitations and reminders wait in mmd_trainer_whatsapp_notification for
--    the WhatsApp agent, which reads GET /courses/api_trainer_whatsapp.

ALTER TABLE course_run_trainer_invitations
    MODIFY COLUMN status ENUM('pending','accepted','declined','blocked','resent','expired') NOT NULL DEFAULT 'pending';

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_run_trainer_invitations' AND COLUMN_NAME = 'reminded_at');
SET @sql := IF(@has = 0, 'ALTER TABLE course_run_trainer_invitations ADD COLUMN reminded_at DATETIME NULL DEFAULT NULL AFTER sent_at', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_runs' AND COLUMN_NAME = 'trainer_invite_due');
SET @sql := IF(@has = 0, 'ALTER TABLE course_runs ADD COLUMN trainer_invite_due TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_runs' AND COLUMN_NAME = 'trainer_invite_exhausted_at');
SET @sql := IF(@has = 0, 'ALTER TABLE course_runs ADD COLUMN trainer_invite_exhausted_at DATETIME NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_product_trainer' AND COLUMN_NAME = 'is_default');
SET @sql := IF(@has = 0, 'ALTER TABLE mmd_product_trainer ADD COLUMN is_default TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN is_starred TINYINT(1) NOT NULL DEFAULT 0', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS mmd_trainer_whatsapp_notification (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    invitation_id INT UNSIGNED NOT NULL,
    run_id        INT UNSIGNED NOT NULL,
    kind          ENUM('invitation','reminder') NOT NULL,
    phone         VARCHAR(32) NOT NULL,
    trainer_name  VARCHAR(255) NOT NULL,
    message       TEXT NOT NULL,
    status        ENUM('pending','sent','failed','dropped') NOT NULL DEFAULT 'pending',
    error         VARCHAR(255) NULL,
    created_at    DATETIME NOT NULL,
    sent_at       DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_invitation_kind (invitation_id, kind),
    KEY idx_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
