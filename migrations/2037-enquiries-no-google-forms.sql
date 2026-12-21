-- 2037: no Google Forms behind the Enquiries links (user request 2026-12-21; rule of 2026-12-20: no Google
-- Forms on SG / MY / GH). Every Enquiries menu item already opens an internal form or a page, except:
--   * /how-to-register-ibf-course.html step 6 linked the old "IBF-STS Training Grant Application Form"
--     (forms.gle). Today the LMS emails the learner the IBF Personal Form or IBF Company Form after they
--     register (registration email), so step 6 says that.
--   * The footer (block_footer_row2_column5, every page) linked the same Google Form as "IBF-STS TG
--     Application Form": now "IBF-STS Funding Guide" -> /how-to-register-ibf-course.html.
-- SG only; exact-text REPLACE, so an edited copy is left alone.

UPDATE cms_page
   SET content = REPLACE(content,
       '<h3>Submit the IBF-STS TG Application Form</h3><p>Complete the <a href="https://forms.gle/GbBM6rAjpSkKg56m7" target="_blank" rel="noopener">IBF-STS Training Grant Application Form</a> so we can process your training grant with IBF.</p>',
       '<h3>Fill Up the IBF Form We Email You</h3><p>After you register, we email you the <strong>IBF Personal Form</strong> (self-sponsored) or the <strong>IBF Company Form</strong> (company-sponsored). Fill it up before the class starts so we can apply for your IBF-STS training grant with IBF.</p>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'how-to-register-ibf-course.html'
   AND content LIKE '%forms.gle/GbBM6rAjpSkKg56m7%';

UPDATE cms_block
   SET content = REPLACE(content,
       '<a href="https://forms.gle/GbBM6rAjpSkKg56m7" title="IBF-STS  Training Grant Application" target="_blank">IBF-STS TG Application Form</a>',
       '<a href="{{store url=''''}}how-to-register-ibf-course.html" title="How to Register an IBF Course and Apply for IBF-STS Funding">IBF-STS Funding Guide</a>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND content LIKE '%forms.gle/GbBM6rAjpSkKg56m7%';
