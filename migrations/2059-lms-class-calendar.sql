-- Non-WSQ classes go to the LMS Admin Calendar, which writes Google Calendar (user request 2026-12-28,
-- Singapore only; MMD_RoleManager_Model_LmsClassCalendar, MMD_AgentApi_Model_LmsClassEdit).
--
-- mmd_lms_class_sync      one row per class: what still has to be sent to the LMS and when, what the
--                         LMS answered last. next_try_at NULL = nothing to send.
-- Days changed on the LMS are kept in course_runs.rescheduled_days (migration 2056).
--
-- Schema only: safe on every site. Nothing is sent until mmd/lms_class_calendar/enabled = 1, which is
-- set by hand on Singapore once the LMS can take the classes.

CREATE TABLE IF NOT EXISTS mmd_lms_class_sync (
  run_id INT UNSIGNED NOT NULL,
  class_id VARCHAR(20) NOT NULL,
  action VARCHAR(10) NOT NULL DEFAULT 'save',
  event_ids TEXT NULL,
  departed TEXT NULL,
  marked VARCHAR(16) NOT NULL DEFAULT '',
  tries SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_try_at DATETIME NULL,
  last_error VARCHAR(500) NULL,
  note VARCHAR(500) NULL,
  synced_at DATETIME NULL,
  PRIMARY KEY (run_id),
  KEY IDX_MMD_LMS_CLASS_SYNC_NEXT (next_try_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
