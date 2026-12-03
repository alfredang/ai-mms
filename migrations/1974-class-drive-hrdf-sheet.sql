-- Class Drive folders (MMD_MobileApi_Helper_ClassDrive): on Malaysia the class folder also holds the
-- HRD Corp PSMB/SBL-KHAS/T3/01 attendance list (user rule 2026-12-03). Remembers its Drive file id so
-- each sync replaces the same file. Column exists on every site (unused outside MY); idempotent.
SET @has_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_class_drive' AND COLUMN_NAME = 'hrdf_file_id');
SET @sql := IF(@has_col = 0,
    'ALTER TABLE `mmd_class_drive` ADD COLUMN `hrdf_file_id` VARCHAR(128) NOT NULL DEFAULT '''' COMMENT ''MY: HRD Corp T3/01 attendance list PDF'' AFTER `xlsx_file_id`',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
