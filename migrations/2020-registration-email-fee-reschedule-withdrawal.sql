-- 2020: SG course registration email, round 2 (user request 2026-12-18).
--   * Fee of a funded course: Original course fee, Course fee after the 50% / 70% subsidy, GST, Final amount
--     (built by MMD_Email_Helper_Registration::detailsHtml; nothing in this file).
--   * "Reschedule your class" and "Withdrawal" sections linking class-reschedule.html and refund-request.html.
--   * The Finance and Operations teams (as the LMS's Company Setting -> Teams): both forms are emailed To the
--     Finance team, Cc the Operations team, and saved in mmd_reschedule_lead / mmd_refund_lead.
--   * The Refund Request page becomes the Withdrawal Form (name, heading, intro; same URL).
-- SG only. Peer-safe: the template is replaced only while it is still the text migration 2019 wrote (MD5);
-- the 2019 text is kept as "New Order (Singapore) (before 2020)". Team rows are INSERT IGNORE, so a list
-- edited on the server is kept.

INSERT IGNORE INTO core_config_data (scope, scope_id, path, value)
SELECT 'default', 0, 'mmd_email/staff_teams/finance', 'sylvia@tertiaryinfotech.com,lakshaya@tertiaryinfotech.com,zulaikha@tertiaryinfotech.com,deepa@tertiaryinfotech.com,tansc@tertiaryinfotech.com' FROM DUAL WHERE @mms_instance = 'SG';
INSERT IGNORE INTO core_config_data (scope, scope_id, path, value)
SELECT 'default', 0, 'mmd_email/staff_teams/operations', 'danny@tertiaryinfotech.com,angch@tertiaryinfotech.com' FROM DUAL WHERE @mms_instance = 'SG';

INSERT INTO core_email_template (template_code, template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, added_at, modified_at, orig_template_code, orig_template_variables)
SELECT 'New Order (Singapore) (before 2020)', template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, NOW(), NOW(), orig_template_code, orig_template_variables
  FROM core_email_template
 WHERE @mms_instance = 'SG' AND template_code = 'New Order (Singapore)' AND MD5(template_text) = '208f7edcf767b15fe5a80cdc4b79e8f7'
   AND NOT EXISTS (SELECT 1 FROM (SELECT template_id FROM core_email_template WHERE template_code = 'New Order (Singapore) (before 2020)') x);

UPDATE core_email_template
   SET template_text = '<div style="margin:0;padding:0;background:#F3F5F8;font-family:Arial,Helvetica,sans-serif;color:#1F2937;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F3F5F8;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="max-width:600px;background:#FFFFFF;border:1px solid #E3E8EF;border-radius:10px;">
<tr><td style="padding:28px 28px 6px;font-size:14px;line-height:22px;">
<p style="margin:0 0 14px;">Dear {{htmlescape var=$order.getCustomerName()}},</p>
<p style="margin:0 0 10px;margin:0 0 18px;">Thank you for registering with Tertiary Infotech Academy. We have received your course registration, and the details are below.</p>
{{var order.getRegistrationDetailsHtml()}}
{{if order.getIsGrantOrder()}}<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">As required by SWDA (formerly SSG), GST is charged on the course fee before funding. We apply the funding for you and invoice you the nett fee.</p>
{{/if}}
{{if order.getIsSwdaPersonal()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Apply for your SWDA funding</h2>
<p style="margin:0 0 10px;">To get the course fee funding, please fill up the <strong>SWDA Personal Form</strong> before the class starts. It takes about 5 minutes.</p>
{{var order.getRegistrationFormsHtml()}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the SWDA Personal Form</strong><br>Scan the QR code above or open the form, and fill up your particulars as shown on your NRIC.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Turn on SkillsFuture Credit (optional)</strong><br>If you wish to use your SkillsFuture Credit, turn on the <strong>SkillsFuture Credit</strong> switch in the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Download the pro forma invoice</strong><br>Download the pro forma invoice from the form, and use it to submit your SkillsFuture Credit claim on the <a href="https://www.myskillsfuture.gov.sg/content/portal/en/index.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">MySkillsFuture portal</a>.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Get your Claim ID</strong><br>MySkillsFuture shows your Claim ID once you submit the claim. Enter the Claim ID in the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit the form</strong><br>Check your details, then submit the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">6</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Receive your invoice</strong><br>Once you submit the form, our system emails you the tax invoice with the nett fee after funding and SkillsFuture Credit.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">7</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay the course fee</strong><br>Pay the amount on the invoice before the class starts, by PayNow or bank transfer (see <strong>Payment</strong> below).</td></tr>
</table>
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">Not using SkillsFuture Credit? Skip steps 2 to 4.</p>
{{/if}}
{{if order.getIsSwdaCompany()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Apply for your SWDA funding</h2>
<p style="margin:0 0 10px;">To get the course fee funding for your staff, please fill up the <strong>SWDA Company Form</strong> before the class starts.</p>
{{var order.getRegistrationFormsHtml()}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the SWDA Company Form</strong><br>Scan the QR code above or open the form, and fill up your company details.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the staff details</strong><br>Add each staff member attending the course, with their particulars as shown on their NRIC or FIN.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Upload the supporting documents</strong><br>Upload the supporting documents the form asks for.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit the form</strong><br>Check the details, then submit the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Receive your invoice</strong><br>Once you submit the form, our system emails you the tax invoice with the nett fee after funding.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">6</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay the course fee</strong><br>Pay the amount on the invoice before the class starts, by PayNow or bank transfer (see <strong>Payment</strong> below).</td></tr>
</table>
{{/if}}
{{if order.getIsIbfPersonal()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Apply for your IBF STS funding</h2>
<p style="margin:0 0 10px;">To get the course fee funding, please fill up the <strong>IBF Personal Form</strong> before the class starts. It takes about 5 minutes.</p>
{{var order.getRegistrationFormsHtml()}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the IBF Personal Form</strong><br>Scan the QR code above or open the form, and fill up your particulars as shown on your NRIC.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Turn on SkillsFuture Credit (optional)</strong><br>If you wish to use your SkillsFuture Credit, turn on the <strong>SkillsFuture Credit</strong> switch in the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Download the pro forma invoice</strong><br>Download the pro forma invoice from the form, and use it to submit your SkillsFuture Credit claim on the <a href="https://www.myskillsfuture.gov.sg/content/portal/en/index.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">MySkillsFuture portal</a>.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Get your Claim ID</strong><br>MySkillsFuture shows your Claim ID once you submit the claim. Enter the Claim ID in the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit the form</strong><br>Check your details, then submit the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">6</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Receive your invoice</strong><br>Once you submit the form, our system emails you the tax invoice with the nett fee after funding and SkillsFuture Credit.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">7</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay the course fee</strong><br>Pay the amount on the invoice before the class starts, by PayNow or bank transfer (see <strong>Payment</strong> below).</td></tr>
</table>
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">Not using SkillsFuture Credit? Skip steps 2 to 4.</p>
{{/if}}
{{if order.getIsIbfCompany()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Apply for your IBF STS funding</h2>
<p style="margin:0 0 10px;">To get the course fee funding for your staff, please fill up the <strong>IBF Company Form</strong> before the class starts.</p>
{{var order.getRegistrationFormsHtml()}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the IBF Company Form</strong><br>Scan the QR code above or open the form, and fill up your company details.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Fill up the staff details</strong><br>Add each staff member attending the course, with their particulars as shown on their NRIC or FIN.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Upload the supporting documents</strong><br>Upload the supporting documents the form asks for.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit the form</strong><br>Check the details, then submit the form.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Receive your invoice</strong><br>Once you submit the form, our system emails you the tax invoice with the nett fee after funding.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">6</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay the course fee</strong><br>Pay the amount on the invoice before the class starts, by PayNow or bank transfer (see <strong>Payment</strong> below).</td></tr>
</table>
{{/if}}
{{if order.getShowSfec()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Use your $10,000 Enhanced SFEC</h2>
<p style="margin:0 0 10px;">With SkillsFuture Enterprise Credit (Enhanced), an eligible company can offset up to 100% of the nett course fee after funding from a $10,000 SFEC wallet, valid until 30 November 2029 (GST is not covered).</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Unlock your $10,000 SFEC wallet</strong><br>Log in to <a href="https://www.ourworkforce.gov.sg/programmes-directory/programme/skillsfuture-enterprise-credit-enhanced" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">OurWorkforce</a> with Corppass (GoBusiness access). In the Funding section, select <strong>Unlock Credit</strong> and complete the five-minute Workforce Questionnaire.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Tell us before you pay</strong><br>Reply to this email to tell us you will use SFEC, before paying the invoice. SFEC cannot be used for a nett fee that has already been paid in full.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit the SFEC claim</strong><br>Apply on this course''s <a href="{{var order.getRegistrationSfecCourseUrl()}}" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">OurWorkforce page</a>, then submit the claim in the SFEC Claims System and upload our invoice (Corppass role: EPJS Enterprise User). Submit from 60 days before to 14 days after the course start date; several staff in the same class can go in one claim.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay the balance</strong><br>SWDA pays us directly after it verifies attendance. Your company pays only the GST and any amount above the wallet balance.</td></tr>
</table>
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">Step-by-step guide with screenshots: our <a href="https://www.tertiarycourses.com.sg/sfec.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">SFEC guide</a>.</p>
{{/if}}
{{if order.getShowPsea()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Pay with your PSEA</h2>
<p style="margin:0 0 10px;">Singapore Citizens with a Post-Secondary Education Account (PSEA) can use it to pay the course fee after funding. You can also use a sibling''s PSEA once your own is used up.</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Check your PSEA balance</strong><br>Log in to MOE''s Student Finance System with Singpass and check your balance.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Download the PSEA withdrawal form</strong><br>Download the <a href="https://www.moe.gov.sg/api/media/94b3eeb8-ceed-47e3-9f58-921b33970c9a/psea-ad-hoc-withdrawal-form.pdf" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">PSEA withdrawal form</a> and fill it up.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Reply with the form attached</strong><br>Reply to this email with the completed form attached.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Authorise the withdrawal</strong><br>We submit the request to MOE. You (and your sibling, if you use their account) authorise it in the Student Finance System. Nothing is withdrawn without this.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>MOE pays us</strong><br>MOE pays us directly. If you have already paid, we refund the amount PSEA covers.</td></tr>
</table>
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">More details: <a href="https://www.moe.gov.sg/financial-matters/psea/overview" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">MOE PSEA overview</a>.</p>
{{/if}}
{{if order.getShowUtap()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Claim UTAP (NTUC members)</h2>
<p style="margin:0 0 10px;">NTUC members can claim 50% of the unfunded course fee under the Union Training Assistance Programme (UTAP), up to $250 a year (aged below 40) or $500 a year (aged 40 and above).</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Keep your membership paid up</strong><br>Make sure your NTUC membership is paid up before the course starts, and during the course.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Pay and attend the course</strong><br>Pay the course fee after funding, attend at least 75% of the course and sit all assessments.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Submit your UTAP claim</strong><br>Within 6 months after the course ends, go to the <a href="https://www.ntuc.org.sg/uportal/programmes/union-training-assistance-programme" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">NTUC U Portal</a>, open UTAP under E-services, log in with Singpass and choose <strong>Course Fee Claim</strong>.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">4</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Upload your documents</strong><br>Enter the nett course fee you paid, and upload your invoice or receipt and your certificate or result slip.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">5</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Receive the payout</strong><br>NTUC usually pays the claim within 4 weeks.</td></tr>
</table>
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">Read more in our <a href="https://www.tertiarycourses.com.sg/utap.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">UTAP guide</a>.</p>
{{/if}}
{{depend order.getIsPaymentDue()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Payment</h2>
{{if order.getIsGrantOrder()}}<p style="margin:0 0 10px;">Please pay the amount on your invoice before the class starts. You can pay by PayNow or bank transfer.</p>
{{else}}<p style="margin:0 0 10px;">Please pay the course fee before the class starts. You can pay by PayNow or bank transfer.</p>
{{/if}}
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"><tr><td width="150" style="padding:0 16px 0 0;vertical-align:top;"><img src="{{var order.getRegistrationPaynowQrUrl()}}" width="140" height="140" alt="PayNow QR code" style="display:block;border:0;width:140px;height:140px;"></td><td style="vertical-align:top;font-size:14px;line-height:22px;">
<p style="margin:0 0 6px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">PayNow</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:4px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Scan the QR code</strong><br>Open your banking app and scan the PayNow QR code, or pay to UEN <strong>201200696W</strong> (Tertiary Infotech Academy Pte. Ltd.).</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Enter the amount</strong><br>{{if order.getIsGrantOrder()}}Enter the amount on your invoice.{{else}}Enter the course fee of <strong>{{var order.getRegistrationTotalText()}}</strong>.{{/if}}</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Add the reference</strong><br>Use your registration number <strong>{{var order.increment_id}}</strong> as the reference.</td></tr>
</table>
</td></tr></table>
</td></tr></table>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<p style="margin:0 0 6px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">Bank transfer</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:22px;">
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Account Name</td><td style="padding:0 0 2px;">Tertiary Infotech Academy Pte. Ltd.</td></tr>
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Account No</td><td style="padding:0 0 2px;"><strong>066-902050-3</strong></td></tr>
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Bank</td><td style="padding:0 0 2px;">DBS Bank</td></tr>
</table>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Transfer the amount</strong><br>{{if order.getIsGrantOrder()}}Transfer the amount on your invoice to the account above.{{else}}Transfer the course fee of <strong>{{var order.getRegistrationTotalText()}}</strong> to the account above.{{/if}}</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>Add the reference</strong><br>Use your registration number <strong>{{var order.increment_id}}</strong> as the reference.</td></tr>
</table>
</td></tr></table>
{{/depend}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Class confirmation</h2>
<p style="margin:0 0 10px;">About a week before the class starts, we will email you the class confirmation with the schedule and venue. If you have not received it 5 days before the class, please check your spam folder or contact us. The Google Calendar invite is not a class confirmation.</p>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Reschedule your class</h2>
<p style="margin:0 0 10px;">To move to another class date, submit the Class Reschedule Request form at least 3 days before the class starts. Your request goes to our Finance and Operations teams, who will reply within 7 working days.</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:4px 0 0;"><tr><td align="center" bgcolor="#0B4F9C" style="border-radius:6px;"><a href="https://www.tertiarycourses.com.sg/class-reschedule.html" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open the Class Reschedule Request form</a></td></tr></table>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Withdrawal</h2>
<p style="margin:0 0 10px;">To withdraw from the class, submit the Withdrawal form. Your request goes to our Finance and Operations teams, who will reply within 7 working days. Any refund follows our <a href="https://www.tertiarycourses.com.sg/cancellation-policy.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">Refund and Cancellation Policy</a>.</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:4px 0 0;"><tr><td align="center" bgcolor="#0B4F9C" style="border-radius:6px;"><a href="https://www.tertiarycourses.com.sg/refund-request.html" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open the Withdrawal form</a></td></tr></table>
</td></tr>
<tr><td style="padding:22px 28px 26px;font-size:14px;line-height:22px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#FFF8E6;border:1px solid #F5D98B;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<p style="margin:0 0 4px;font-weight:bold;">Have a question?</p>
<p style="margin:0;">Email <a href="mailto:enquiry@tertiaryinfotech.com" style="color:#0B4F9C;font-weight:bold;">enquiry@tertiaryinfotech.com</a> or call <strong>+65 6100 0613</strong> (Monday to Sunday, 9am to 6pm, except public holidays).</p>
</td></tr></table>
<p style="margin:20px 0 14px;">Thank you for choosing us as your learning partner.</p>
<p style="margin:0;">Best regards,<br>Tertiary Infotech Academy</p>
</td></tr></table>
<p style="margin:14px 0 0;font-size:12px;line-height:18px;color:#6B7280;">Tertiary Infotech Academy Pte. Ltd. &middot; UEN 201200696W</p>
</td></tr></table>
</div>',
       template_styles = NULL, modified_at = NOW()
 WHERE @mms_instance = 'SG' AND template_code = 'New Order (Singapore)' AND MD5(template_text) = '208f7edcf767b15fe5a80cdc4b79e8f7';

-- The Refund Request page (/refund-request.html, category 277) becomes the Withdrawal Form (user request
-- 2026-12-18). The URL stays, so links in old emails keep working. Each change applies only while the
-- value is still the one it replaces. Category flat data: reindex catalog_category_flat after deploy.
UPDATE catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.attribute_code = 'name' AND a.entity_type_id = 3
   SET v.value = 'Withdrawal Form'
 WHERE @mms_instance = 'SG' AND v.entity_id = 277 AND v.store_id = 0 AND v.value = 'Refund Request';

UPDATE cms_block
   SET content = REPLACE(REPLACE(REPLACE(content,
         '>Refund Request</h2>', '>Withdrawal Form</h2>'),
         'Requesting a refund? Please review', 'Withdrawing from a class? Please review'),
         'Our team will review your request and respond to you.',
         'Your request goes to our Finance and Operations teams, who will reply within 7 working days.'),
       title = 'Withdrawal Form Landing', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'refund_landing' AND MD5(content) = '434a42c60a681dcac7638eb443941489';
