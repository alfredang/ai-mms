-- Singapore only. Add the OurWorkforce walkthrough before the existing claims section.
SET @claim_heading := '<h2>From course booking to claim submission</h2>';

SET @wallet_walkthrough := '<section id="sfec-wallet-walkthrough" aria-labelledby="sfec-wallet-heading">
  <h2 id="sfec-wallet-heading">How to unlock your SFEC wallet on OurWorkforce</h2>
  <figure class="mmd-blog-figure">
    <a href="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-locked-a92203665b4f.webp">
      <img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-locked-a92203665b4f.webp" width="616" height="413" style="max-width:616px" loading="lazy" decoding="async" alt="OurWorkforce funding card showing a locked SFEC wallet and the Unlock Credit button">
    </a>
    <figcaption>1. In the Funding section on OurWorkforce, select <strong>Unlock Credit</strong>.</figcaption>
  </figure>
  <figure class="mmd-blog-figure">
    <a href="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-questionnaire-532470d21f24.webp">
      <img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-questionnaire-532470d21f24.webp" width="1156" height="916" loading="lazy" decoding="async" alt="SFEC activation page showing the workforce questionnaire steps and the Get Started button">
    </a>
    <figcaption>2. Select <strong>Get Started</strong> and complete the five-minute Workforce Questionnaire.</figcaption>
  </figure>
  <figure class="mmd-blog-figure">
    <a href="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-active-585697e0800f.webp">
      <img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/blog/inline-sfec-wallet-active-585697e0800f.webp" width="1176" height="657" loading="lazy" decoding="async" alt="Active SFEC wallet showing a S$10,000 available balance beside the Workforce Questionnaire results">
    </a>
    <figcaption>3. Check that your wallet shows <strong>Active</strong> and review your available balance and questionnaire results.</figcaption>
  </figure>
</section>';

UPDATE mmd_blog_post
SET content = REPLACE(content, @claim_heading, CONCAT(@wallet_walkthrough, CHAR(10), CHAR(10), @claim_heading)),
    updated_at = UTC_TIMESTAMP()
WHERE @mms_instance = 'SG'
  AND url_key = 'sfec-enhanced-claims-employer-guide'
  AND LOCATE(BINARY @claim_heading, BINARY content) > 0
  AND LOCATE('id="sfec-wallet-walkthrough"', content) = 0;
