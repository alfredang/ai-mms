-- 2017: the "Agentic Workflow Stopped Alert" email (migration 2001) told staff to set its To and Cc
-- under "Registration → Email alerts and escalation"; the lists are on the Non-WSQ Registration
-- workflow's Email Alerts tab. Same text as app/locale/en_US/template/email/mmd/sop_flow_stopped.html.
-- Generic (no site content), so every site gets it. Peer-safe: only a row still holding the 2001
-- sentence is changed, so a site's own edited wording is kept.
UPDATE core_email_template
   SET template_text = REPLACE(template_text,
         'To and Cc: Agentic Workflows → Registration → Email alerts and escalation.',
         'To and Cc: Agentic Workflows → Non-WSQ Registration → Email Alerts.'),
       modified_at = NOW()
 WHERE template_code = 'Agentic Workflow Stopped Alert'
   AND template_text LIKE '%To and Cc: Agentic Workflows → Registration → Email alerts and escalation.%';
