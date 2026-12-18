-- 2019: the course registration (New Order) email in the clean format of the class emails
-- (user request 2026-12-18). No banner. Dear <buyer>, the registration details card, then:
--   SG: four formats by funding route, each with the QR code + link of its form and the steps
--       (SWDA Personal, SWDA Company, IBF Personal, IBF Company), PayNow + bank transfer steps.
--   MY: booking received, what happens next, HRD Corp (no form yet).
--   GH: simple: details, calendar invite, Ecobank QR payment, company invoice.
-- Dynamic parts come from the order (MMD_Proforma_Model_Order -> MMD_Email_Helper_Registration).
-- Peer-safe: each site's template is replaced only while it is still the text it was on
-- 2026-12-18 (MD5), so an edit made on the Email Templates page since is kept. The old text is
-- kept as "<name> (before 2026-12-18)" for rollback. Plain UPDATE/INSERT ... WHERE @mms_instance.

-- SG
INSERT INTO core_email_template (template_code, template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, added_at, modified_at, orig_template_code, orig_template_variables)
SELECT 'New Order (Singapore) (before 2026-12-18)', template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, NOW(), NOW(), orig_template_code, orig_template_variables
  FROM core_email_template
 WHERE @mms_instance = 'SG' AND template_code = 'New Order (Singapore)' AND MD5(template_text) = 'b8ff4381f391928da61c597417a7452e'
   AND NOT EXISTS (SELECT 1 FROM (SELECT template_id FROM core_email_template WHERE template_code = 'New Order (Singapore) (before 2026-12-18)') x);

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
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Postponement or withdrawal</h2>
<p style="margin:0 0 10px;">Please let us know at least 3 days before the class starts. See our <a href="https://www.tertiarycourses.com.sg/cancellation-policy.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">Refund and Cancellation Policy</a>.</p>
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
 WHERE @mms_instance = 'SG' AND template_code = 'New Order (Singapore)' AND MD5(template_text) = 'b8ff4381f391928da61c597417a7452e';

-- MY
INSERT INTO core_email_template (template_code, template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, added_at, modified_at, orig_template_code, orig_template_variables)
SELECT 'New Order (Malaysia) (before 2026-12-18)', template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, NOW(), NOW(), orig_template_code, orig_template_variables
  FROM core_email_template
 WHERE @mms_instance = 'MY' AND template_code = 'New Order (Malaysia)' AND MD5(template_text) = '157aeaa4c2aa2759c341880b79a3a690'
   AND NOT EXISTS (SELECT 1 FROM (SELECT template_id FROM core_email_template WHERE template_code = 'New Order (Malaysia) (before 2026-12-18)') x);

UPDATE core_email_template
   SET template_text = '<div style="margin:0;padding:0;background:#F3F5F8;font-family:Arial,Helvetica,sans-serif;color:#1F2937;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F3F5F8;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="max-width:600px;background:#FFFFFF;border:1px solid #E3E8EF;border-radius:10px;">
<tr><td style="padding:28px 28px 6px;font-size:14px;line-height:22px;">
<p style="margin:0 0 14px;">Dear {{htmlescape var=$order.getCustomerName()}},</p>
<p style="margin:0 0 10px;margin:0 0 10px;">Thank you for your course booking with Tertiary Courses Malaysia. We have received your booking request, and the details are below.</p>
<p style="margin:0 0 10px;margin:0 0 18px;">The course date and trainer availability are subject to confirmation. This email is not a quotation, invoice or confirmation that the class will proceed.</p>
{{var order.getRegistrationDetailsHtml()}}
<p style="margin:8px 0 0;font-size:13px;line-height:20px;color:#4B5563;">The fees shown are indicative only. Final pricing is in the official quotation.</p>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">What happens next</h2>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:14px 0 0;">
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">1</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>We check the course date</strong><br>Our team checks the course date and trainer availability.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">2</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>We send you the quotation</strong><br>We contact you to confirm the registration and send the quotation. No payment is collected online.</td></tr>
<tr><td width="34" style="padding:0 12px 14px 0;vertical-align:top;"><div style="width:26px;height:26px;line-height:26px;border-radius:13px;background:#0B4F9C;color:#FFFFFF;font-size:13px;font-weight:bold;text-align:center;">3</div></td><td style="padding:2px 0 14px;vertical-align:top;font-size:14px;line-height:22px;"><strong>You receive the calendar invite</strong><br>Once the date is confirmed, we send you a Google Calendar invite with the schedule and venue. If you have not received it within 3 days, please check your spam folder or contact us.</td></tr>
</table>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">HRD Corp</h2>
<p style="margin:0 0 10px;">If your registration is company-sponsored and your company is registered with HRD Corp, we send the training documents your employer needs to apply for the grant in e-TRiS before the training starts. Grant approval and reimbursement remain subject to HRD Corp requirements, the employer&rsquo;s available levy and the approved grant details. <a href="{{store url="hrd-corp-claimable-courses.html"}}" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">How the HRD Corp process works</a></p>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Cancellation and refund</h2>
<p style="margin:0 0 10px;">We reserve the right to cancel the course if there are not enough participants or the trainer is not available due to unforeseen circumstances. We refund 100% upon cancellation; the refund may take 7 working days.</p>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Directions</h2>
<p style="margin:0 0 10px;">Enter KL Gateway Mall and go to Level G. Beside H&amp;M, next to the shop New Market, take the small hallway to the bookstore (flower stall and escalator on your left). Go straight to the glass door beside the bookstore marked KL Gateway Corporate Office Suite and take the second glass door. Ring the bell; security will register you (bring your identity card). Our training centre is at G-3A-02: tell the receptionist Level 3A or 4. Take the stairs beside the receptionist to the KL Gateway Corporate Office Suite Block G sign, walk straight through the car park, turn left at the signboard, tap the access card at the door, and take the lift to Level 4.</p>
</td></tr>
<tr><td style="padding:22px 28px 26px;font-size:14px;line-height:22px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#FFF8E6;border:1px solid #F5D98B;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<p style="margin:0 0 4px;font-weight:bold;">Have a question?</p>
<p style="margin:0;">Email <a href="mailto:sales@tertiarycourses.com.my" style="color:#0B4F9C;font-weight:bold;">sales@tertiarycourses.com.my</a>, call <strong>+60 3-7931 9658</strong> (Monday to Friday, 9am to 5pm) or WhatsApp <strong>+60 11 2324 4187</strong>.</p>
</td></tr></table>
<p style="margin:20px 0 14px;">Thank you for choosing us as your learning partner.</p>
<p style="margin:0;">Best regards,<br>Tertiary Courses Malaysia</p>
</td></tr></table>
<p style="margin:14px 0 0;font-size:12px;line-height:18px;color:#6B7280;">Certificates are issued by Tertiary Infotech Sdn. Bhd. (Reg. No. 1187680-U) &middot; G-3A-02, Corporate Office Suite, KL Gateway, No. 2, Jalan Kerinchi, Gerbang Kerinchi Lestari, 59200 Kuala Lumpur, Malaysia</p>
</td></tr></table>
</div>',
       template_styles = NULL, modified_at = NOW()
 WHERE @mms_instance = 'MY' AND template_code = 'New Order (Malaysia)' AND MD5(template_text) = '157aeaa4c2aa2759c341880b79a3a690';

-- GH
INSERT INTO core_email_template (template_code, template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, added_at, modified_at, orig_template_code, orig_template_variables)
SELECT 'New Order (Ghana) (before 2026-12-18)', template_text, template_styles, template_type, template_subject,
       template_sender_name, template_sender_email, NOW(), NOW(), orig_template_code, orig_template_variables
  FROM core_email_template
 WHERE @mms_instance = 'GH' AND template_code = 'New Order (Ghana)' AND MD5(template_text) = '526fe2381e96581485367dc5e365bcd4'
   AND NOT EXISTS (SELECT 1 FROM (SELECT template_id FROM core_email_template WHERE template_code = 'New Order (Ghana) (before 2026-12-18)') x);

UPDATE core_email_template
   SET template_text = '<div style="margin:0;padding:0;background:#F3F5F8;font-family:Arial,Helvetica,sans-serif;color:#1F2937;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#F3F5F8;"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="max-width:600px;background:#FFFFFF;border:1px solid #E3E8EF;border-radius:10px;">
<tr><td style="padding:28px 28px 6px;font-size:14px;line-height:22px;">
<p style="margin:0 0 14px;">Dear {{htmlescape var=$order.getCustomerName()}},</p>
<p style="margin:0 0 10px;margin:0 0 18px;">Thank you for your course registration with Tertiary Courses Ghana. We have received your registration, and the details are below.</p>
{{var order.getRegistrationDetailsHtml()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Calendar invite</h2>
<p style="margin:0 0 10px;">We will send you a Google Calendar invite to confirm the course schedule and venue. If you have not received it within 3 days, please check your spam folder or contact us.</p>
{{depend order.getIsPaymentDue()}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Payment by Ecobank QR code</h2>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#F7F9FC;border:1px solid #E3E8EF;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%"><tr><td width="150" style="padding:0 16px 0 0;vertical-align:top;"><img src="https://www.tertiarycourses.com.gh/media/wysiwyg/ghana-qrcode.jpg" width="140" alt="Ecobank QR code" style="display:block;border:0;width:140px;height:auto;"></td><td style="vertical-align:top;font-size:14px;line-height:22px;">
<p style="margin:0 0 6px;font-size:12px;font-weight:bold;letter-spacing:.5px;color:#6B7280;text-transform:uppercase;">Ecobank QR code</p>
<p style="margin:0 0 10px;">Scan the QR code with your banking app and pay the course fee.</p>
<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="font-size:14px;line-height:22px;">
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Merchant</td><td style="padding:0 0 2px;">TERTIARY COURSES GHANA CO</td></tr>
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Merchant ID</td><td style="padding:0 0 2px;">356582051</td></tr>
<tr><td style="padding:0 16px 2px 0;white-space:nowrap;color:#6B7280;vertical-align:top;">Terminal ID</td><td style="padding:0 0 2px;">32617184</td></tr>
</table>
</td></tr></table>
</td></tr></table>
{{/depend}}
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Company invoice</h2>
<p style="margin:0 0 10px;">If your company needs an invoice for payment, reply to this email to request an official invoice.</p>
<h2 style="margin:26px 0 8px;font-size:16px;line-height:22px;color:#0B4F9C;">Cancellation and refund</h2>
<p style="margin:0 0 10px;">We reserve the right to cancel the course if there are not enough participants or the trainer is not available due to unforeseen circumstances. We refund 100% upon cancellation.</p>
</td></tr>
<tr><td style="padding:22px 28px 26px;font-size:14px;line-height:22px;">
<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:10px 0 0;background:#FFF8E6;border:1px solid #F5D98B;border-radius:8px;"><tr><td style="padding:14px 18px;font-size:14px;line-height:22px;">
<p style="margin:0 0 4px;font-weight:bold;">Have a question?</p>
<p style="margin:0;">Email <a href="mailto:info@tertiarycourses.com.gh" style="color:#0B4F9C;font-weight:bold;">info@tertiarycourses.com.gh</a>, call <strong>+233 55 050 3980</strong> (Monday to Sunday, 10am to 6pm) or SMS / WhatsApp <strong>+233 26 852 5463</strong>.</p>
</td></tr></table>
<p style="margin:20px 0 14px;">Thank you for choosing us as your learning partner.</p>
<p style="margin:0;">Best regards,<br>Tertiary Courses Ghana</p>
</td></tr></table>
<p style="margin:14px 0 0;font-size:12px;line-height:18px;color:#6B7280;">Tertiary Courses Ghana</p>
</td></tr></table>
</div>',
       template_styles = NULL, modified_at = NOW()
 WHERE @mms_instance = 'GH' AND template_code = 'New Order (Ghana)' AND MD5(template_text) = '526fe2381e96581485367dc5e365bcd4';
