-- The non-funded path no longer depends on TMS for throttling.
SET @sql = IF(@mms_instance = 'SG',
  'CREATE TABLE IF NOT EXISTS mmd_certificate_request_limit (
     bucket CHAR(64) CHARACTER SET ascii PRIMARY KEY, expires_at DATETIME NOT NULL,
     hits SMALLINT UNSIGNED NOT NULL, KEY idx_expiry (expires_at)
   ) ENGINE=InnoDB', 'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

-- Update the existing Singapore template without replacing the staff-edited signature.
SET @history = 'You can also view and download your certificates from Certificate History in your learner dashboard.';
SET @linked = 'You can also view and download your certificates from <a href="https://www.tertiarycourses.com.sg/learnerlogin/">Certificate History in your learner dashboard</a>.';
UPDATE core_email_template
SET template_subject='Certificate Link (Non Funded; C-xxx)',
    template_text=CASE
      WHEN template_text LIKE '%https://www.tertiarycourses.com.sg/learnerlogin/%' THEN template_text
      WHEN LOCATE(BINARY @history, BINARY template_text)>0 THEN REPLACE(BINARY template_text,BINARY @history,BINARY @linked)
      ELSE REPLACE(BINARY template_text,'{{var certificate_links}}',BINARY CONCAT('{{var certificate_links}}<br><br>',@linked))
    END,
    modified_at=NOW()
WHERE @mms_instance='SG' AND template_code='Certificate Request - Non-funded Courses'
  AND (template_subject='Your requested non-funded course certificates'
    OR template_text NOT LIKE '%https://www.tertiarycourses.com.sg/learnerlogin/%');
