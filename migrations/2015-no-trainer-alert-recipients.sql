-- "No trainer left to invite" escalation gets its own email lists (user rule 2026-12-18):
-- To Deepa and Tan SC, Cc the Operation team (Danny and Alfred). Edited afterwards on
-- Agentic Workflows -> Trainer Assignment -> Email Alerts (mmd/trainer_invitation/alert_to|cc).
--
-- Singapore only: MY and GH set their own people. Only fills an empty value, so a list
-- saved on the page is never overwritten.

SET @is_sg := IF(@mms_instance = 'SG', 1, 0);

SET @sql := IF(@is_sg = 1,
  'INSERT INTO core_config_data (scope, scope_id, path, value) VALUES
     (''default'', 0, ''mmd/trainer_invitation/alert_to'', ''deepa@tertiaryinfotech.com, tansc@tertiaryinfotech.com''),
     (''default'', 0, ''mmd/trainer_invitation/alert_cc'', ''danny@tertiaryinfotech.com, angch@tertiaryinfotech.com'')
   ON DUPLICATE KEY UPDATE value = IF(value IS NULL OR value = '''', VALUES(value), value)',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
