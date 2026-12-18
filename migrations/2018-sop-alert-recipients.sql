-- "Non-WSQ Registration workflow stopped" alert (MMD_WorkflowGuides_Model_FlowAlert): Singapore had no
-- To saved, so the hourly check could never email anyone, though the workflow says it does
-- (user decision 2026-12-18: To Danny, Cc Alfred, as the "Order did not reach the LMS" alert).
-- Edited afterwards on Agentic Workflows -> Non-WSQ Registration -> Email Alerts (mmd/sop_alert/to|cc).
--
-- Singapore only: MY and GH set their own people. Only fills an empty value, so a list saved on
-- the page is never overwritten.

SET @is_sg := IF(@mms_instance = 'SG', 1, 0);

SET @sql := IF(@is_sg = 1,
  'INSERT INTO core_config_data (scope, scope_id, path, value) VALUES
     (''default'', 0, ''mmd/sop_alert/to'', ''danny@tertiaryinfotech.com''),
     (''default'', 0, ''mmd/sop_alert/cc'', ''angch@tertiaryinfotech.com'')
   ON DUPLICATE KEY UPDATE value = IF(value IS NULL OR value = '''', VALUES(value), value)',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
