-- Singapore employer guide to claiming SFEC (Enhanced) for training.
-- Checked against the December 2026 SWDA employer information pack and provider FAQ.
SET @is_sg := IF(@mms_instance = 'SG', 1, 0);
SET @slug := 'sfec-enhanced-claims-employer-guide';

INSERT INTO mmd_blog_post (
    title, url_key, excerpt, content, author, status, published_at,
    related_skus, hero_image_url, meta_title, meta_description, meta_keywords,
    likes, linkedin_urn, linkedin_org_urn, facebook_post_id, created_at, updated_at
)
SELECT
    'How to Claim SFEC Enhanced for Staff Training',
    'sfec-enhanced-claims-employer-guide',
    'Singapore employers can unlock a fresh S$10,000 SFEC wallet. Learn how to check eligibility, offset training fees upfront and submit a claim on time.',
    '<p>Singapore employers can now use the redesigned <strong>SkillsFuture Enterprise Credit (SFEC) (Enhanced)</strong> to reduce eligible training fees upfront. The scheme launched on <strong>1 December 2026</strong>. Eligible companies can unlock a fresh <strong>S$10,000 digital wallet</strong> valid until <strong>30 November 2029</strong>. For qualifying employer-sponsored training, it can cover up to 100% of the net fee after government subsidies, excluding GST and subject to your available balance. The previous SFEC reimbursement scheme ended on 30 November 2026 and unused credit expired. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf">Read SWDA''s employer information pack</a>.</p>

<h2>Check your company and employee eligibility</h2>
<p>Check your company''s status on OurWorkforce. Under the enhanced scheme, employers must have employed at least three Singapore Citizens or Permanent Residents each month from January to December 2025, have been up to date with Skills Development Levy contributions for that period, and have a non-inactive ACRA status. Eligible companies complete the Workforce Questionnaire on OurWorkforce to unlock the wallet.</p>
<p>For a training claim, the employee must be a Singapore Citizen or Permanent Resident directly employed by the claiming company at the course start date and receive statutory employment benefits and contributions from that employer. The company must sponsor the employee and be responsible for fees for an eligible SWDA-funded course run. Check the programme''s requirements with the training provider. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf">See the employer and employee eligibility rules</a>.</p>

<h2>From course booking to claim submission</h2>
<figure class="mmd-blog-figure">
  <img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-employer-training-invoice-e4750e23cd1e.webp" width="1280" height="721" loading="lazy" decoding="async" alt="Two colleagues reviewing a course invoice next to a laptop in a Singapore office">
</figure>
<ol>
  <li><strong>Assign Corppass access.</strong> Ask your administrator to grant GoBusiness access for the person unlocking the wallet and the <em>EPJS Enterprise User</em> role under SWDA E-Services for the person submitting the claim.</li>
  <li><strong>Tell your training provider before paying.</strong> Confirm the course run and expected fee offset. Ask for a breakdown showing the subsidy, net course fee, intended SFEC deduction, GST and any amount your company needs to pay. The provider must enter the enrolment in TPGateway before you can claim. If the full net fee has already been paid, SFEC (Enhanced) cannot be used for that payment.</li>
  <li><strong>Submit the claim and upload the invoice.</strong> Use the SFEC Claims System once the enrolment appears. If the final invoice will only be issued later, SWDA may accept a pro forma invoice or equivalent document showing the course, trainee and fee details. You can include several employees in one claim if they are enrolled in the same course run.</li>
  <li><strong>Track the claim after submission.</strong> The system reserves the applicable credits. Once SWDA verifies attendance and the employment relationship, the provider can request the payout directly. If the claim is rejected or withdrawn, the reserved credits return to the wallet and the outstanding net fee is payable to the provider.</li>
</ol>
<p><strong>Put the employer deadline in your calendar.</strong> You can submit from 60 days before the course start date through 14 days after it starts. For a course starting on <strong>12 April 2027</strong>, the claim window is <strong>11 February to 26 April 2027</strong>. Submit as soon as the enrolment and supporting document are ready. The provider has a separate payout deadline of 180 days from the course start date. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf#page=5">Employer claim rules</a> &middot; <a href="https://www.tpgateway.gov.sg/faq/skillsfuture-enterprise-credit-enhanced">TPGateway provider FAQ</a>.</p>

<h2>How much should finance budget?</h2>
<p>Suppose three employees attend the same eligible run. After course subsidies, the total net fee is S$900. For this illustration, GST is S$270 and the company has S$700 left in its wallet.</p>
<table>
  <thead><tr><th scope="col">Amount on the booking</th><th scope="col">Illustrative total</th></tr></thead>
  <tbody>
    <tr><th scope="row">Net fee after subsidies, before GST</th><td>S$900</td></tr>
    <tr><th scope="row">SFEC offset from available credit</th><td>&minus;S$700</td></tr>
    <tr><th scope="row">GST payable</th><td>+S$270</td></tr>
    <tr><th scope="row">Company pays</th><td><strong>S$470</strong></td></tr>
  </tbody>
</table>
<p>The wallet uses the available S$700, leaving S$200 of the net fee plus GST for the employer. With at least S$900 available, the company would pay the S$270 GST only in this example. Use the provider''s fee breakdown for your actual budget. The same wallet can also support eligible Job Redesign+ and NACE mentorship projects under separate rules. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf#page=6">See offset limits by programme</a>.</p>

<h2>Plan your team''s 2027 training</h2>
<p>Start with one skills gap and a course run your team can attend. If staff spend hours preparing monthly reports, consider <a href="https://www.tertiarycourses.com.sg/casl-data-analytics-with-excel.html">CASL Data Analytics with Excel</a> or <a href="https://www.tertiarycourses.com.sg/casl-excel-power-query-and-power-pivot.html">CASL Excel Power Query and Power Pivot</a>. Share the course reference, preferred dates and headcount so we can help confirm the run and prepare a fee breakdown. <a href="https://www.tertiarycourses.com.sg/contacts"><strong>Ask about employer-sponsored training</strong></a>.</p>',
    'Tertiary Infotech Academy', 1, UTC_TIMESTAMP(),
    'TGS-2026064861,TGS-2026064177',
    'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/auto-20261208-021945-how-to-claim-sfec-enhanced-for-staff-training.png',
    'SFEC Enhanced Claims Guide for Singapore Employers',
    'Unlock the S$10,000 SFEC Enhanced wallet, check staff eligibility, read the course invoice and submit your employer-sponsored training claim on time.',
    'SFEC Enhanced, SkillsFuture Enterprise Credit, SFEC claims, employer-sponsored training',
    100 + MOD(CRC32(@slug), 101), 'manual-skip', 'manual-skip', 'manual-skip',
    UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM DUAL
WHERE @is_sg = 1 AND NOT EXISTS (SELECT 1 FROM mmd_blog_post WHERE url_key = @slug);

INSERT IGNORE INTO mmd_blog_post_tag (post_id, tag_id)
SELECT p.post_id, t.tag_id
FROM mmd_blog_post p
JOIN tag t ON t.name IN ('SFEC', 'SkillsFuture', 'Corporate Training')
WHERE @is_sg = 1 AND p.url_key = @slug;
