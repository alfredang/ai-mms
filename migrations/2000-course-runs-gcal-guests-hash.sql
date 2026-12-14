-- One-way Google Calendar writer (non-WSQ classes): remember the roster already written to the
-- class's event, so an unchanged class costs no Calendar API call. Runs on every site.
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_runs' AND COLUMN_NAME = 'gcal_guests_hash');
SET @sql := IF(@has = 0, 'ALTER TABLE course_runs ADD COLUMN gcal_guests_hash CHAR(40) NULL DEFAULT NULL', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
