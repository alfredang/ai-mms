-- Editable MMS transactional templates. Preserve staff edits on replay.
SET @cr_signature := '<p>Please let us know if you need anything else. Thank you.</p>
<p>Best regards,<br>Support Team<br>Tertiary Infotech Academy<br>
Tel: 61000613 | Email: <a href="mailto:support@tertiaryinfotech.com">support@tertiaryinfotech.com</a> |
WhatsApp: <a href="https://wa.me/6588666375">https://wa.me/6588666375</a></p></div>';

INSERT INTO core_email_template (template_code,template_text,template_type,template_subject,added_at,modified_at)
SELECT 'Certificate Request - Non-funded Courses',
 CONCAT('<div style="font:15px/1.6 Arial,sans-serif;color:#1a2a4a;max-width:640px">
<p>Hello {{var learner_name}},</p>
<p>As requested, please use the following links to download your non-funded course certificates.</p>
<p style="overflow-wrap:anywhere">{{var certificate_links}}</p>
<p>You can also view and download your certificates from Certificate History in your learner dashboard.</p>
<p>Your commitment to learning and professional growth is commendable, and we wish you continued success in applying your new skills.</p>', @cr_signature),
 2,'Your requested non-funded course certificates',NOW(),NOW()
FROM DUAL WHERE @mms_instance = 'SG' AND NOT EXISTS
 (SELECT 1 FROM core_email_template WHERE template_code='Certificate Request - Non-funded Courses');

INSERT INTO core_email_template (template_code,template_text,template_type,template_subject,added_at,modified_at)
SELECT 'Certificate Request - No Competent Record',
 CONCAT('<div style="font:15px/1.6 Arial,sans-serif;color:#1a2a4a;max-width:640px">
<p>Hello {{var learner_name}},</p>
<p><strong>No competent record found yet.</strong></p>
<p>We could not find a matching record for the courses you requested. If you recently completed a course, your results may still be pending. Please check your course code or reply to this email for help.</p>', @cr_signature),
 2,'Update on your certificate request',NOW(),NOW()
FROM DUAL WHERE @mms_instance = 'SG' AND NOT EXISTS
 (SELECT 1 FROM core_email_template WHERE template_code='Certificate Request - No Competent Record');
