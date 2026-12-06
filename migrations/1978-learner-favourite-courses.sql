-- Browse Courses (learner dashboard): a learner stars a course as a favourite.
-- One row per learner per course, keyed by the learner's email (the same key
-- course_run_enrolments uses). Runs on every site (SG/MY/GH), schema only,
-- no data. Safe to re-run.

CREATE TABLE IF NOT EXISTS `mmd_learner_favourite_course` (
    `favourite_id`  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `learner_email` VARCHAR(255) NOT NULL COMMENT 'lower-case',
    `product_id`    INT UNSIGNED NOT NULL,
    `created_at`    DATETIME NOT NULL COMMENT 'UTC',
    PRIMARY KEY (`favourite_id`),
    UNIQUE KEY `uq_mmd_learner_fav` (`learner_email`, `product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
