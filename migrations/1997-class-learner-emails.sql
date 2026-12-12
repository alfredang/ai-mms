-- 1997: non-WSQ class emails to learners (MMD_RoleManager_Model_ClassLearnerMail, daily 10:00 SGT).
--
-- mmd_class_learner_mail      one row per learner per email per class start date, so each email
--                             goes once (a rescheduled class gets a fresh one); failed rows are
--                             retried at later runs, up to 3 attempts.
-- mmd_class_calendar_learner  learners registered from the guests of a class's Google Calendar
--                             events (audit trail; check-in replaces the name made from the email).
--
-- Tables only, created on every site (the sender itself runs on SG production only). Idempotent.

CREATE TABLE IF NOT EXISTS `mmd_class_learner_mail` (
    `id`            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    `run_id`        INT UNSIGNED      NOT NULL,
    `start_date`    DATE              NOT NULL,
    `learner_email` VARCHAR(255)      NOT NULL,
    `purpose`       VARCHAR(32)       NOT NULL COMMENT 'final_confirmation / lms_welcome',
    `status`        VARCHAR(16)       NOT NULL COMMENT 'sending / sent / failed',
    `attempts`      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `last_error`    VARCHAR(500)      NULL,
    `created_at`    DATETIME          NOT NULL,
    `updated_at`    DATETIME          NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_class_learner_mail` (`run_id`, `start_date`, `learner_email`, `purpose`),
    KEY `idx_class_learner_mail_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mmd_class_calendar_learner` (
    `run_id`        INT UNSIGNED NOT NULL,
    `learner_email` VARCHAR(255) NOT NULL,
    `learner_name`  VARCHAR(255) NOT NULL,
    `event_id`      VARCHAR(255) NOT NULL,
    `created_at`    DATETIME     NOT NULL,
    PRIMARY KEY (`run_id`, `learner_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
