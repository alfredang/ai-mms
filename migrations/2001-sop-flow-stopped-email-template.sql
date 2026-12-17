-- 2001: the "Agentic Workflow Stopped Alert" email template (MMD_WorkflowGuides_Model_FlowAlert),
-- so its wording can be edited in System > Email Templates on every site. Same text as
-- app/locale/en_US/template/email/mmd/sop_flow_stopped.html. Generic (no site content), so every
-- site gets it. INSERT IGNORE on the unique template_code keeps a site's own edited copy.
-- cc_emails exists since migration 1998; the alert's To and Cc are saved on the Agentic Workflows page.
INSERT IGNORE INTO core_email_template (template_code, template_text, template_type, template_subject, added_at, modified_at)
VALUES ('Agentic Workflow Stopped Alert',
'<div style="font-family:Arial,sans-serif;font-size:14px;color:#1f2937;line-height:1.5;">
<p>Hello,</p>
<p>The <strong>{{var workflow}}</strong> workflow on {{var site}} has <strong>stopped</strong>.</p>
<p><strong>Why:</strong> {{var reason}}<br><strong>Last finished run:</strong> {{var last_run}}</p>
<p>While it is stopped, new website orders are not turned into classes. Open the Agentic Workflows page to see the current status: <a href="{{var link}}">{{var link}}</a></p>
<p style="color:#6b7280;font-size:12px;">Sent by the hourly workflow check, once a day for the same cause. To and Cc: Agentic Workflows → Registration → Email alerts and escalation.</p>
</div>',
2, 'Workflow STOPPED: {{var workflow}} ({{var site}})', NOW(), NOW());
