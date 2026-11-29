-- Class folders on Google Drive (MMD_MobileApi_Helper_ClassDrive, user rule 2026-11-30):
-- each class's Drive folder, its attendance PDF + Excel files (replaced in place) and
-- the photos trainers take in the TC LMS apps.
-- Runs identically on every site; idempotent. Drive is written only where the site
-- has a Drive credential.

CREATE TABLE IF NOT EXISTS `mmd_class_drive` (
    `run_id`          INT UNSIGNED  NOT NULL COMMENT 'course_runs.run_id',
    `folder_id`       VARCHAR(128)  NOT NULL DEFAULT '' COMMENT 'Drive folder of the class',
    `folder_name`     VARCHAR(255)  NULL,
    `pdf_file_id`     VARCHAR(128)  NOT NULL DEFAULT '' COMMENT 'signed attendance PDF',
    `xlsx_file_id`    VARCHAR(128)  NOT NULL DEFAULT '' COMMENT 'attendance workbook',
    `att_fingerprint` CHAR(32)      NOT NULL DEFAULT '' COMMENT 'attendance + signatures at the last upload',
    `synced_at`       DATETIME      NULL COMMENT 'UTC, last attendance upload',
    `error`           VARCHAR(500)  NULL COMMENT 'last failure, cleared on success',
    `updated_at`      DATETIME      NOT NULL,
    PRIMARY KEY (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mmd_class_drive_photo` (
    `photo_id`    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `run_id`      INT UNSIGNED  NOT NULL,
    `file_id`     VARCHAR(128)  NOT NULL COMMENT 'Drive file',
    `file_name`   VARCHAR(255)  NOT NULL,
    `uploaded_by` VARCHAR(255)  NOT NULL COMMENT 'lower-case email of the trainer',
    `created_at`  DATETIME      NOT NULL COMMENT 'UTC',
    PRIMARY KEY (`photo_id`),
    KEY `idx_run` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
