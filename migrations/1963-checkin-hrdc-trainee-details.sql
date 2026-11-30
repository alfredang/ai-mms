-- 1963 — Malaysia QR check-in: HRD Corp trainee details on the class roster.
--
-- On the MY site the check-in form also asks for the trainee's employer, NRIC /
-- passport number, citizenship and sex, the columns of the HRD Corp attendance
-- list PSMB/SBL-KHAS/T3/01. They are kept on the learner's enrolment row for the
-- class and printed, with the check-in signature, on the T3/01 PDF from
-- E-Attendance. Other sites never fill them.
--
-- Country-safe: course_run_enrolments exists on every site; each column is
-- guarded so a re-run is a no-op ('DO 0', never 'SELECT 1').

SET @c := (SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'course_run_enrolments' AND column_name = 'learner_employer');
SET @sql := IF(@c = 0, 'ALTER TABLE course_run_enrolments ADD COLUMN learner_employer VARCHAR(200) NULL AFTER learner_phone', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'course_run_enrolments' AND column_name = 'learner_nric');
SET @sql := IF(@c = 0, 'ALTER TABLE course_run_enrolments ADD COLUMN learner_nric VARCHAR(40) NULL AFTER learner_employer', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'course_run_enrolments' AND column_name = 'learner_citizenship');
SET @sql := IF(@c = 0, 'ALTER TABLE course_run_enrolments ADD COLUMN learner_citizenship VARCHAR(40) NULL AFTER learner_nric', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'course_run_enrolments' AND column_name = 'learner_sex');
SET @sql := IF(@c = 0, 'ALTER TABLE course_run_enrolments ADD COLUMN learner_sex VARCHAR(10) NULL AFTER learner_citizenship', 'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
