-- Send record for the completed-class push to the TMS (payroll).
-- One row per class run. status 'sent' = the TMS accepted it (never sent again);
-- 'failed' = retried by the next 5-minute cron run. Table only: no SG content, so no SG guard.

CREATE TABLE IF NOT EXISTS `mmd_class_completed_push` (
    `run_id`     INT UNSIGNED NOT NULL,
    `class_id`   VARCHAR(20)  NULL,
    `status`     VARCHAR(16)  NOT NULL DEFAULT 'failed',
    `attempts`   INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` VARCHAR(512) NULL,
    `sent_at`    DATETIME     NULL,
    `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
