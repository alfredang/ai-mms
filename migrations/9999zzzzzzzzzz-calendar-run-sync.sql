-- Calendar integration metadata only. Existing classes, applicants and orders remain authoritative.
CREATE TABLE IF NOT EXISTS mmd_calendar_run_link (
  run_id INT UNSIGNED NOT NULL PRIMARY KEY,
  identity_hash CHAR(64) NOT NULL,
  calendar_id VARCHAR(255) NOT NULL,
  class_key VARCHAR(255) NOT NULL,
  sessions_json MEDIUMTEXT NOT NULL,
  state VARCHAR(32) NOT NULL,
  warnings_json TEXT NOT NULL,
  synced_at DATETIME NOT NULL,
  UNIQUE KEY uk_identity (identity_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS mmd_calendar_event_link (
  identity_hash CHAR(64) NOT NULL PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  calendar_id VARCHAR(255) NOT NULL,
  event_id VARCHAR(255) NOT NULL,
  KEY idx_run (run_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
CREATE TABLE IF NOT EXISTS mmd_calendar_sync_receipt (
  identity_hash CHAR(64) NOT NULL PRIMARY KEY,
  run_id INT UNSIGNED NULL,
  state VARCHAR(32) NOT NULL,
  detail_json MEDIUMTEXT NOT NULL,
  checked_at DATETIME NOT NULL,
  KEY idx_run (run_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
