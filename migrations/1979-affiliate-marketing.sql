-- Affiliate Marketing (MMD_Affiliate), modelled on the ai-pei affiliate feature.
--
-- An affiliate shares www.<site>/affiliate-<code>. The visit stores the code in the
-- tc_aff cookie (90 days). When that browser gets a cart, the quote is tied to the
-- affiliate (mmd_affiliate_quote). The 15-minute cron turns every order placed from such
-- a quote into one referral per course (mmd_affiliate_referral). A referral earns the
-- affiliate's commission (default 50 in the site currency) once the learner attends the
-- class; the admin records payouts (mmd_affiliate_payout). Affiliates sign in at
-- /affiliate/account with an emailed one-time code to see their referrals and payouts.
--
-- Partner-safe: DDL only, no data, no store guard needed (CREATE TABLE IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS `mmd_affiliate` (
    `affiliate_id`          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    `code`                  VARCHAR(64)    NOT NULL COMMENT 'tracking code: /affiliate-<code>',
    `name`                  VARCHAR(255)   NOT NULL,
    `email`                 VARCHAR(255)   NOT NULL COMMENT 'login + payout contact',
    `phone`                 VARCHAR(50)    NULL,
    `notes`                 TEXT           NULL,
    `commission_amount`     DECIMAL(10,2)  NOT NULL DEFAULT 50.00 COMMENT 'per attended learner, site currency',
    `is_active`             TINYINT(1)     NOT NULL DEFAULT 1,
    `clicks`                INT UNSIGNED   NOT NULL DEFAULT 0,
    `login_code_hash`       CHAR(64)       NULL,
    `login_code_expires_at` DATETIME       NULL,
    `login_code_attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `login_code_sent_at`    DATETIME       NULL,
    `last_login_at`         DATETIME       NULL,
    `created_at`            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`affiliate_id`),
    UNIQUE KEY `uk_code` (`code`),
    UNIQUE KEY `uk_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mmd_affiliate_quote` (
    `quote_id`     INT UNSIGNED NOT NULL COMMENT 'sales_flat_quote.entity_id',
    `affiliate_id` INT UNSIGNED NOT NULL,
    `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`quote_id`),
    KEY `idx_affiliate` (`affiliate_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mmd_affiliate_referral` (
    `referral_id`        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `affiliate_id`       INT UNSIGNED  NOT NULL,
    `order_id`           INT UNSIGNED  NOT NULL,
    `order_item_id`      INT UNSIGNED  NOT NULL,
    `order_increment_id` VARCHAR(50)   NULL,
    `learner_name`       VARCHAR(255)  NULL,
    `learner_email`      VARCHAR(255)  NULL,
    `learner_phone`      VARCHAR(50)   NULL,
    `product_id`         INT UNSIGNED  NULL,
    `course_sku`         VARCHAR(64)   NULL,
    `course_name`        VARCHAR(255)  NULL,
    `course_date`        VARCHAR(255)  NULL COMMENT 'Course Date option as booked',
    `class_start_date`   DATE          NULL,
    `status`             VARCHAR(16)   NOT NULL DEFAULT 'registered' COMMENT 'registered|attended|paid|cancelled',
    `commission_amount`  DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `attended_at`        DATETIME      NULL,
    `payout_id`          INT UNSIGNED  NULL,
    `created_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`referral_id`),
    UNIQUE KEY `uk_order_item` (`order_item_id`),
    KEY `idx_affiliate_status` (`affiliate_id`, `status`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mmd_affiliate_payout` (
    `payout_id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `affiliate_id`        INT UNSIGNED  NOT NULL,
    `amount`              DECIMAL(10,2) NOT NULL,
    `referral_count`      INT UNSIGNED  NOT NULL DEFAULT 0,
    `paid_at`             DATE          NOT NULL,
    `reference`           VARCHAR(128)  NULL COMMENT 'bank / PayNow reference',
    `note`                VARCHAR(255)  NULL,
    `created_by_admin_id` INT UNSIGNED  NULL,
    `created_at`          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`payout_id`),
    KEY `idx_affiliate` (`affiliate_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
