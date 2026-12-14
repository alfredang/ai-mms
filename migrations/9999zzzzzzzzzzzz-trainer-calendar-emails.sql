-- Alternate Calendar identities for the existing MMS trainer account.
CREATE TABLE IF NOT EXISTS mmd_trainer_calendar_email (
  email VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  KEY idx_trainer_calendar_email_user (user_id),
  CONSTRAINT fk_trainer_calendar_email_user FOREIGN KEY (user_id)
    REFERENCES admin_user (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8;
