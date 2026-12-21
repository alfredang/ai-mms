-- 2039: footer "Training Grant and Subsidy" reorganised; no Google file or form behind it (user request
-- 2026-12-21; rule of 2026-12-20: no Google Forms on SG / MY / GH).
--   * "WSQ Grant Application Excel File for Company Sponsored" (a Google Sheets download) is gone: a
--     company-sponsored WSQ registration now gets the SWDA Company Form from the LMS by email. The menu item
--     "SWDA Company Form (Company-Sponsored)" opens the WSQ guide at the step that explains it.
--   * "SkillsFuture Credit (SFC)" -> "SkillsFuture Credit (SFC) Claim": the claim is made through the SWDA
--     Personal Form the LMS emails (proforma invoice, MySkillsFuture claim, Claim ID), so the guide says that.
--   * SFEC opens on this site (was an absolute URL in a new tab). Order: WSQ items, IBF, then UTAP.
-- The SWDA forms are per class / per registration (/enrol/<runId>, /company-enrol/<token>), so the menu
-- links our guide pages, never the forms themselves.
-- SG only. Each statement runs once: the footer only while the Excel link is there, each page only while
-- its old text is there, so an edited copy is left alone.

UPDATE cms_block
   SET content = CONCAT(
       LEFT(content, LOCATE('<ul class="bullet">', content, LOCATE('Training Grant and Subsidy</h6>', content)) - 1),
       '<ul class="bullet">\r\n',
       '<li><a href="{{store url=''''}}how-to-register-wsq-course.html" title="How to Register a WSQ Course">Step by Step Guide for WSQ Courses</a></li>\r\n',
       '<li><a href="{{store url=''''}}how-to-register-wsq-course.html#swda-forms" title="SWDA Company Form for Company-Sponsored WSQ Courses">SWDA Company Form (Company-Sponsored)</a></li>\r\n',
       '<li><a href="{{store url=''''}}how-to-claim-skillsfuture-credit.html" title="How to Claim SkillsFuture Credit with the SWDA Personal Form">SkillsFuture Credit (SFC) Claim</a></li>\r\n',
       '<li><a href="{{store url=''''}}sfec.html" title="SkillsFuture Enterprise Credit (SFEC)">SkillsFuture Enterprise Credit (SFEC)</a></li>\r\n',
       '<li><a href="/psea-submission/" title="Submit PSEA Form">Submit PSEA Form</a></li>\r\n',
       '<li><a href="https://www.wsg.gov.sg/programmes-and-initiatives/workfare-skills-support-scheme-individuals.html" title="Workfare Skills Support (WSS)" target="_blank" rel="noopener">Workfare Skills Support (WSS) FAQ</a></li>\r\n',
       '<li><a href="{{store url=''''}}how-to-register-ibf-course.html" title="How to Register an IBF Course and Apply for IBF-STS Funding">IBF-STS Funding Guide</a></li>\r\n',
       '<li><a href="{{store url=''''}}utap.html" title="NTUC UTAP Funding and AI Tool Subscription">NTUC UTAP Funding &amp; AI Tool Subscription</a></li>\r\n',
       '<li><a href="https://utap.ntuc.org.sg/onlineClaim" title="Submit UTAP Claim" target="_blank" rel="noopener">Submit UTAP Claim</a></li>\r\n',
       '</ul>',
       SUBSTRING(content, LOCATE('</ul>', content, LOCATE('Training Grant and Subsidy</h6>', content)) + 5)),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND content LIKE '%Training Grant and Subsidy</h6>%'
   AND content LIKE '%docs.google.com/spreadsheets/d/1X7FQuyMa_-bhyPJZi256OPTfmzBsEtJA%';

UPDATE cms_page
   SET content = CONCAT(
       LEFT(content, LOCATE('<div class="tcf"><div class="tcf-hero">', content) - 1),
       '<div class="tcf"><div class="tcf-hero"><p class="e">SkillsFuture Credit</p><h1>How to Claim SkillsFuture Credit</h1><p>Singaporeans aged 25 and above can use their SkillsFuture Credit to pay part of the nett fee of a WSQ course at Tertiary Infotech Academy. You make the claim through the SWDA Personal Form we email you after you register.</p></div>',
       '<div class="tcf-steps">',
       '<div class="tcf-step"><div class="tcf-num">1</div><div class="tcf-card"><h3>Register as Self-Sponsored</h3><p>Register for your WSQ course (course code starting with <strong>TGS-</strong>) and choose Self-Sponsored. At checkout, answer <strong>Yes</strong> to &ldquo;Will you use SkillsFuture Credit (SFC)?&rdquo; and enter the amount you want to claim.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">2</div><div class="tcf-card"><h3>Open the SWDA Personal Form We Email You</h3><p>After you register, we email you the <strong>SWDA Personal Form</strong>, already filled in with the details you gave at checkout. Check your details and keep &ldquo;Will you use SkillsFuture Credit (SFC)?&rdquo; on Yes.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">3</div><div class="tcf-card"><h3>Download Your Proforma Invoice</h3><p>The form makes a proforma invoice for your class, showing the course fee, the WSQ subsidy, GST and the nett fee to pay.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">4</div><div class="tcf-card"><h3>Submit Your Claim on MySkillsFuture</h3><p>Press the form&rsquo;s <strong>Submit SFC claim on MySkillsFuture</strong> button and sign in with Singpass. Choose your class (the form shows its start date and Course Run ID), claim up to the nett fee and upload the proforma invoice. Note the Claim ID that MySkillsFuture shows.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">5</div><div class="tcf-card"><h3>Enter Your Claim ID and Submit</h3><p>Enter the Claim ID in the SWDA Personal Form and submit it before your class starts. We enrol you with SWDA (formerly SSG), the credit is paid to Tertiary Infotech Academy, and you pay only the balance.</p></div></div>',
       '</div>',
       '<div class="tcf-note"><strong>Before you choose Yes:</strong> make sure you have enough SkillsFuture Credit balance. The S$4,000 SkillsFuture Credit (Mid-Career) top-up cannot be used for these courses: only your other SkillsFuture Credit balance can. Did not get the form? Check your spam folder or <a href="{{store direct_url=''contacts''}}">contact us</a>.</div>',
       '<div class="tcf-cta"><a href="{{store url=''''}}">Browse SkillsFuture-Claimable Courses</a></div></div>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'how-to-claim-skillsfuture-credit.html'
   AND content LIKE '%Follow these steps to submit your claim through the MySkillsFuture portal.%'
   AND content LIKE '%<div class="tcf"><div class="tcf-hero">%';

UPDATE cms_page
   SET content = CONCAT(
       LEFT(content, LOCATE('<div class="tcf-steps">', content) - 1),
       '<div class="tcf-steps">',
       '<div class="tcf-step"><div class="tcf-num">1</div><div class="tcf-card"><h3>Browse WSQ Courses</h3><p>Find WSQ-funded courses (course code starting with <strong>TGS-</strong>) at <a href="https://www.tertiarycourses.com.sg/">tertiarycourses.com.sg</a>.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">2</div><div class="tcf-card"><h3>Choose Your Course Date</h3><p>Select your course and the available class date (course run) that suits you.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">3</div><div class="tcf-card"><h3>Add to Cart &amp; Choose Sponsorship</h3><p>Add the course to your cart and choose Self-Sponsored or Employer-Sponsored.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">4</div><div class="tcf-card"><h3>Check Out</h3><p><strong>Self-sponsored:</strong> enter your name as per NRIC, NRIC / FIN, date of birth, nationality, highest education level and mobile number, and say whether you will use SkillsFuture Credit. <strong>Company-sponsored:</strong> enter the contact person and the company name and UEN. Then choose how to pay the nett fee after subsidy.</p></div></div>',
       '<div class="tcf-step" id="swda-forms" style="scroll-margin-top:140px"><div class="tcf-num">5</div><div class="tcf-card"><h3>Fill Up the SWDA Form We Email You</h3><p><strong>Company-sponsored:</strong> we email the contact person the <strong>SWDA Company Form</strong> for the company details with UEN, each learner&rsquo;s particulars and supporting documents such as the latest CPF contribution statement. It replaces the old WSQ grant application Excel file. <strong>Self-sponsored:</strong> if a detail is missing or you will use SkillsFuture Credit, we email you the <strong>SWDA Personal Form</strong>, already filled in. Fill up the form before the class starts.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">6</div><div class="tcf-card"><h3>Receive Confirmation</h3><p>Tertiary Infotech Academy enrols you with SWDA (formerly SSG), and you receive a confirmation email with your class details.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">7</div><div class="tcf-card"><h3>Claim SkillsFuture Credit (Optional)</h3><p>Singaporeans aged 25+ can pay part of the nett fee with SkillsFuture Credit through the SWDA Personal Form. See <a href="{{store url=''''}}how-to-claim-skillsfuture-credit.html">How to Claim SkillsFuture Credit</a>.</p></div></div>',
       '<div class="tcf-step"><div class="tcf-num">8</div><div class="tcf-card"><h3>Attend &amp; Get Certified</h3><p>Attend the class, complete the assessment, and receive your WSQ Statement of Attainment.</p></div></div>',
       '</div><div class="tcf-cta"><a href="{{store url=''''}}">Browse WSQ Funded Courses</a></div></div>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'how-to-register-wsq-course.html'
   AND content LIKE '%<h3>Provide Enrolment Details</h3>%'
   AND content LIKE '%<div class="tcf-steps">%';
