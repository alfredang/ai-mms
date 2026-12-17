-- One Google Calendar event per class day (user rule 2026-12-18, as ai-lms-tms
-- course_run_calendar_event): a multi-day non-WSQ class gets a one-time,
-- non-recurring event on every class day, all with the same Google Meet link.
-- MMD_RoleManager_Model_Cron_GoogleCalendarSync keeps one row per class day here;
-- day 1 is also course_runs.gcal_event_id, which other readers use.
--
-- Schema only, no content: safe on every site (SG, MY, GH).

CREATE TABLE IF NOT EXISTS mmd_class_gcal_day (
  run_id     INT UNSIGNED NOT NULL,
  event_date DATE         NOT NULL,
  event_id   VARCHAR(255) NOT NULL,
  PRIMARY KEY (run_id, event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
