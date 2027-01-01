-- Class Withdrawal Confirmation with more detail (user request 2027-01-02): class ID, order number, the
-- amount paid and the course link. Sent by MMD_Refund_Model_Service::sendConfirmation for a non-WSQ class
-- (and for a WSQ class when the LMS does not send the learner's email itself).
-- Rows are added beside the ones they belong to, so wording staff changed in Transactional Emails stays.
-- Neutral wording for SG, MY and GH; runs once, and again changes nothing.

UPDATE `core_email_template`
   SET `template_text` = REPLACE(`template_text`,
'<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Course code</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_code}}</td></tr>',
'<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Course code</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var course_code}}</td></tr>
{{depend class_id}}<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Class ID</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var class_id}}</td></tr>{{/depend}}')
 WHERE `template_code` = 'Class Withdrawal Confirmation' AND `template_text` NOT LIKE '%{{var class_id}}%';

UPDATE `core_email_template`
   SET `template_text` = REPLACE(`template_text`,
'<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Refund requested</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var refund_text}}</td></tr>',
'{{depend order_ref}}<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Order or invoice number</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var order_ref}}</td></tr>{{/depend}}
{{depend paid_text}}<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Amount paid</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var paid_text}}</td></tr>{{/depend}}
<tr><td style="padding:8px 0;color:#64748b;border-bottom:1px solid #eef2f7;">Refund requested</td><td style="padding:8px 0;border-bottom:1px solid #eef2f7;">{{var refund_text}}</td></tr>')
 WHERE `template_code` = 'Class Withdrawal Confirmation' AND `template_text` NOT LIKE '%{{var order_ref}}%';

UPDATE `core_email_template`
   SET `template_text` = REPLACE(`template_text`,
'<p style="margin:0 0 14px;">If this is not what you asked for, reply to this email and we will help.</p>',
'{{depend course_url}}<p style="margin:0 0 14px;"><strong>If you would like to join us on another date</strong></p>
<p style="margin:0 0 14px;"><a href="{{var course_url}}" style="display:inline-block;background:#0d9488;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:bold;">Choose a new date</a></p>{{/depend}}
<p style="margin:0 0 14px;">If this is not what you asked for, reply to this email and we will help.</p>'), `modified_at` = NOW()
 WHERE `template_code` = 'Class Withdrawal Confirmation' AND `template_text` NOT LIKE '%{{var course_url}}%';
