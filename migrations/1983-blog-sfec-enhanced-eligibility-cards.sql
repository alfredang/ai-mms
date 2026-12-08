-- SG only. Replace the original eligibility section and update the headline and its rendered cover.
SET @old_eligibility := '<h2>Check your company and employee eligibility</h2>
<p>Check your company''s status on OurWorkforce. Under the enhanced scheme, employers must have employed at least three Singapore Citizens or Permanent Residents each month from January to December 2025, have been up to date with Skills Development Levy contributions for that period, and have a non-inactive ACRA status. Eligible companies complete the Workforce Questionnaire on OurWorkforce to unlock the wallet.</p>
<p>For a training claim, the employee must be a Singapore Citizen or Permanent Resident directly employed by the claiming company at the course start date and receive statutory employment benefits and contributions from that employer. The company must sponsor the employee and be responsible for fees for an eligible SWDA-funded course run. Check the programme''s requirements with the training provider. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf">See the employer and employee eligibility rules</a>.</p>';

SET @new_eligibility := '<section class="mmd-sfec-eligibility" id="eligibility" aria-labelledby="sfec-eligibility-heading">
  <h2 id="sfec-eligibility-heading">Who qualifies for SFEC (Enhanced)?</h2>

  <h3>Company eligibility</h3>
  <p class="mmd-sfec-period"><strong>Qualifying period</strong> 1 January to 31 December 2025</p>
  <div class="mmd-sfec-grid">
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">3+</span>
      <h4>At least 3 local employees</h4>
      <p>Employ at least three Singapore Citizens or Permanent Residents every month of the qualifying period.</p>
    </div>
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">SDL</span>
      <h4>Levy up to date</h4>
      <p>Be current on Skills Development Levy (SDL) contributions for the qualifying period.</p>
    </div>
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">ACRA</span>
      <h4>Business registration</h4>
      <p>Have an ACRA registration status other than inactive.</p>
    </div>
  </div>

  <h3>Employee and course eligibility</h3>
  <div class="mmd-sfec-grid mmd-sfec-grid--training">
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">SC / PR</span>
      <h4>Citizenship or residency</h4>
      <p>The trainee must be a Singapore Citizen or Permanent Resident.</p>
    </div>
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">Day 1</span>
      <h4>Direct employment</h4>
      <p>The trainee must be directly employed by the claiming company on the course start date and receive statutory benefits and contributions from that employer.</p>
    </div>
    <div class="mmd-sfec-card">
      <span class="mmd-sfec-key" aria-hidden="true">SWDA</span>
      <h4>Employer-sponsored course</h4>
      <p>The company must sponsor the trainee and be responsible for the fees. Confirm that the course run is SWDA-funded and meets the programme requirements.</p>
    </div>
  </div>

  <p class="mmd-sfec-next"><strong>Unlock the wallet on OurWorkforce.</strong> Check your company status and complete the Workforce Questionnaire if eligible. <a href="https://file.go.gov.sg/sfec-faq-employer.pdf#page=4">Read the official eligibility rules</a>.</p>
</section>';

UPDATE mmd_blog_post
SET title = 'Claim New Enhanced SFEC from 1 Dec',
    meta_title = 'Claim New Enhanced SFEC from 1 Dec 2026',
    hero_image_url = 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/auto-20261208-041643-claim-new-enhanced-sfec-from-1-dec.png',
    content = REPLACE(content, @old_eligibility, @new_eligibility),
    updated_at = UTC_TIMESTAMP()
WHERE @mms_instance = 'SG'
  AND url_key = 'sfec-enhanced-claims-employer-guide'
  AND hero_image_url = 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/auto-20261208-021945-how-to-claim-sfec-enhanced-for-staff-training.png'
  AND LOCATE(BINARY @old_eligibility, BINARY content) > 0;
