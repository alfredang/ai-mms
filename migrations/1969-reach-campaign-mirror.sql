-- Hostinger Reach newsletter copies (MailerLite -> Reach migration, Dec 2026).
-- One row per flyer newsletter that is also sent through Reach. Reach's API
-- cannot schedule, so the cron mmd_marketing_reach_senddue sends each row at
-- its send_at. Runs on every site (SG/MY/GH), schema only, no data: nothing
-- happens until mmd_marketing/reach/mode is set on that site. Safe to re-run.

CREATE TABLE IF NOT EXISTS `mmd_reach_campaign` (
    `reach_id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `newsletter_id`       INT UNSIGNED NOT NULL,
    `country_code`        CHAR(2) NULL,
    `subject`             VARCHAR(255) NOT NULL,
    `campaign_uuid`       VARCHAR(64) NULL,
    `template_uuid`       VARCHAR(64) NULL,
    `send_at`             DATETIME NOT NULL COMMENT 'site local time, same clock as newsletters.scheduled_send_at',
    `status`              VARCHAR(16) NOT NULL DEFAULT 'pending' COMMENT 'pending, sending, sent, cancelled, failed, skipped',
    `attempts`            TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_error`          TEXT NULL,
    `stats_json`          TEXT NULL,
    `sent_at`             DATETIME NULL COMMENT 'site local time',
    `created_at`          DATETIME NOT NULL COMMENT 'site local time',
    `updated_at`          DATETIME NOT NULL COMMENT 'site local time',
    PRIMARY KEY (`reach_id`),
    UNIQUE KEY `uniq_mmd_reach_campaign_newsletter` (`newsletter_id`),
    KEY `idx_mmd_reach_campaign_due` (`status`, `send_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
