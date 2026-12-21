-- 2038: "Withdrawal Form" renamed "Class Withdrawal Form" (user request 2026-12-21), to match "Class Reschedule
-- Form" in the Enquiries > Learner Support menu. The PSEA Withdrawal Form (MOE) is a different form, untouched.
--   * menu item (category url_key 'class-withdrawal-form'; url_key and link unchanged)
--   * /class-withdrawal.html page title + heading
--   * /refund-request.html landing block link text
--   * verification code email (template 'Class Withdrawal Verification Code (OTP)') subject + body
-- SG only; every change only while the old text is still there (peer-safe, idempotent).
-- After deploy: "Category Flat Data" indexer + cache flush.

SET @a_uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'url_key');
SET @a_nm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'name');
SET @wd_cat := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'class-withdrawal-form' LIMIT 1);

UPDATE catalog_category_entity_varchar
   SET value = 'Class Withdrawal Form'
 WHERE @mms_instance = 'SG' AND entity_id = @wd_cat AND attribute_id = @a_nm AND value = 'Withdrawal Form';

UPDATE cms_page
   SET title = IF(title = 'Withdrawal Form', 'Class Withdrawal Form', title),
       content_heading = IF(content_heading = 'Withdrawal Form', 'Class Withdrawal Form', content_heading),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'class-withdrawal.html'
   AND (title = 'Withdrawal Form' OR content_heading = 'Withdrawal Form');

UPDATE cms_block
   SET content = REPLACE(content, 'font-weight:600">Withdrawal Form</a> instead.', 'font-weight:600">Class Withdrawal Form</a> instead.'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'refund_landing'
   AND content LIKE '%font-weight:600">Withdrawal Form</a> instead.%';

UPDATE core_email_template
   SET template_subject = REPLACE(template_subject, 'Your Withdrawal Form verification code', 'Your Class Withdrawal Form verification code'),
       template_text = REPLACE(template_text, 'for the <strong>Withdrawal Form</strong> is:', 'for the <strong>Class Withdrawal Form</strong> is:'),
       modified_at = NOW()
 WHERE @mms_instance = 'SG' AND template_code = 'Class Withdrawal Verification Code (OTP)'
   AND (template_subject LIKE '%Your Withdrawal Form verification code%' OR template_text LIKE '%for the <strong>Withdrawal Form</strong> is:%');
