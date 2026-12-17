-- 2002: the trainer invitation emails become editable Email Templates rows (System > Email Templates),
-- read by MMD_RoleManager_Model_TrainerInvitationService. Same wording as the built-in text, which
-- stays as the fallback when a row is missing or empty. Generic (no site content): every site gets
-- them. INSERT IGNORE on the unique template_code keeps a site's own edited copy.
-- {{var schedule}} = the course schedule lines, {{var buttons}} = the Accept / Decline buttons;
-- the signature is added by the code. The Cc is saved on the SOP page (mmd/trainer_invitation/cc).
INSERT IGNORE INTO core_email_template (template_code, template_text, template_type, template_subject, added_at, modified_at)
VALUES
('Trainer Invitation',
'<p style="margin:0 0 12px;">Hi {{var trainer_name}},</p>
<p style="margin:0 0 12px;">We hope this message finds you well. As one of our valued trainers, we are pleased to invite you to conduct the upcoming session of the <strong>{{var course_title}}</strong> course.</p>
{{var schedule}}
<p style="margin:14px 0;"><strong>Note:</strong> Each day represents 8 hours of training (evening classes are around 3 hours each). Detailed timing and dates will be sent upon acceptance.</p>
<p style="margin:0 0 12px;">To help us finalize the schedule, we kindly ask that you confirm your availability to teach this session by <strong>{{var confirm_by}}</strong>.</p>
<p style="margin:0 0 12px;">You can confirm simply by clicking the Accept or Decline button below. If you have any questions regarding the course details, logistics, or terms, please do not hesitate to reach out to us.</p>
{{var buttons}}
<p style="margin:0 0 12px;">Thank you very much for your time and support. We look forward to your response and hope to work with you on this session.</p>',
2, '{{var company}} LMS - Trainer Invitation for {{var course_title}} ({{var class_id}})', NOW(), NOW()),
('Trainer Invitation Accepted (thank you)',
'<p style="margin:0 0 12px;">Hi {{var trainer_name}},</p>
<p style="margin:0 0 12px;">Thank you for confirming your availability for the upcoming training session. We appreciate your commitment and support.</p>
<p style="margin:18px 0 4px;"><strong>Course Schedule Confirmation</strong></p>
<p style="margin:0;"><strong>Course Title:</strong> {{var course_title}}</p>
<p style="margin:0;"><strong>Course Code:</strong> {{var course_code}}</p>
<p style="margin:0;"><strong>Course Run ID:</strong> {{var class_id}}</p>
<p style="margin:0;"><strong>Start Date:</strong> {{var start_date}}</p>
<p style="margin:0;"><strong>End Date:</strong> {{var end_date}}</p>
<p style="margin:14px 0 12px;">Our team will be in touch with the confirmed training details shortly. A reminder will be sent closer to the course date to keep you updated.</p>
<p style="margin:0 0 12px;">Thank you once again for partnering with us. We look forward to working with you to make this class a success!</p>',
2, 'Thank You for Accepting - {{var course_title}} ({{var class_id}})', NOW(), NOW()),
('Trainer Invitation Declined (thank you)',
'<p style="margin:0 0 12px;">Hi {{var trainer_name}},</p>
<p style="margin:0 0 12px;">Thank you for letting us know. We completely understand and truly appreciate your response.</p>
<p style="margin:0 0 12px;">While we&rsquo;re sorry to miss you for this session, we sincerely look forward to working with you on future training opportunities.</p>
<p style="margin:0 0 12px;">Thank you once again for your support and collaboration. We value your partnership and hope to connect again soon.</p>',
2, 'Thank You for Your Response - {{var course_title}} ({{var class_id}})', NOW(), NOW());
