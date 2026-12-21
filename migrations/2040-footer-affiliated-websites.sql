-- 2040: footer "Our Websites" -> "Our Affiliated Website", ten links in the order asked (user request 2026-12-21).
-- SG footer CMS block block_footer_row2_column5. Every URL checked 200 on 2026-12-21.
-- SG only. Runs once: only while the old heading is there, so an edited copy is left alone.

UPDATE cms_block
   SET content = CONCAT(
       LEFT(content, LOCATE('<h6 class="block-title heading">Our  Websites</h6>', content) - 1),
       '<h6 class="block-title heading">Our Affiliated Website</h6>\r\n',
       '<div class="block-content">\r\n',
       '<ul class="bullet">\r\n',
       '<li><a target="_blank" rel="noopener" href="https://www.tertiaryinfotech.com/">TIA AI and SSG Services</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://www.tertiaryinfotech.edu.sg/">Tertiary Infotech Academy PEI</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://lms-tms.tertiaryinfotech.com/">Access to TIA TMS</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://exams.tertiaryinfotech.com/">Tertiary Exams</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://iot.tertiaryinfotech.com/">Tertiary IoT</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://workplacelearning.tertiaryinfotech.com/">Tertiary Workplace Learner</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://tapcard.tertiaryinfotech.com/">Tertiary Tapcard</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://socialmediapost.tertiaryinfotech.com/">Tertiary Social Media Post</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://ai4kids.tertiarycourses.com.sg/">Tertiary AI4Kids</a></li>\r\n',
       '<li><a target="_blank" rel="noopener" href="https://www.tertiarytraining.com/">Tertiary Training</a></li>\r\n',
       '</ul>',
       SUBSTRING(content, LOCATE('</ul>', content, LOCATE('<h6 class="block-title heading">Our  Websites</h6>', content)) + 5)),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND content LIKE '%<h6 class="block-title heading">Our  Websites</h6>%';
