-- Keep the exact teaching dates for a manual move, including any gaps.
-- NULL keeps the standard order / Calendar schedule for untouched runs.
SET @ddl = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE()
    AND table_name='course_runs' AND column_name='rescheduled_days'),
    'DO 0', 'ALTER TABLE course_runs ADD COLUMN rescheduled_days TEXT NULL');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
