-- 2043: SG footer reorganised (user request 2026-12-21).
--   Information              + Contact Us and Regional Franchisee (moved from Enquires).
--   Enquires              -> Learner Support: every form and guide for an individual learner
--                            (SWDA Personal Form, SFC, PSEA, IBF-STS, UTAP, WSS, reschedule, withdrawal,
--                            refund, course feedback, assessment appeal, SOA).
--   Training Grant and Subsidy -> Company Training Support: every company form and service
--                            (Enhanced SFEC, SWDA Company Form, corporate / customised training,
--                            course, SCTP and WPL development).
-- SG only; the live footer block only (the retired-store copies are on no store). The block uses CRLF.
-- Both statements need the old "Enquires" heading, so each runs once; the Information list goes first.

SET @h1 := '<h6 class="block-title heading">Information</h6>';
SET @h2 := '<h6 class="block-title heading">Enquires</h6>';
SET @h3 := '<h6 class="block-title heading">Training Grant and Subsidy</h6>';

SET @info := CONCAT(@h1, '\r\n<div class="block-content">\r\n<ul class="bullet">\r\n',
  '<li><a href="{{store direct_url="about-us.html"}}">About Us</a></li>\r\n',
  '<li><a href="{{store direct_url="contacts"}}">Contact Us</a></li>\r\n',
  '<li><a href="{{store url=''''}}franchising-application.html">Regional Franchisee</a></li>\r\n',
  '<li><a href="{{store url=''''}}cancellation-policy.html">Course Cancellation & Refund Policy</a></li>\r\n',
  '<li><a href="{{store url=''''}}privacy-policy.html">Disclaimer & Privacy Policy</a></li>\r\n',
  '<li><a href="{{store url=''''}}faq.html">FAQ</a></li>\r\n',
  '<li><a href="{{store url=''''}}payment-methods.html">Payment Methods</a></li>\r\n',
  '<li><a href="{{store url=''''}}catalog/seo_sitemap/category/">Sitemap</a></li>\r\n',
  '</ul>');

SET @support := CONCAT('<h6 class="block-title heading">Learner Support</h6>\r\n<div class="block-content">\r\n<ul class="bullet">\r\n',
  '<li><a href="{{store url=''''}}how-to-register-wsq-course.html" title="How to Register a WSQ Course">Step by Step Guide for WSQ Courses</a></li>\r\n',
  '<li><a href="{{store url=''''}}swda-personal-form/" title="SWDA Personal Form for self-sponsored WSQ and CASL courses">SWDA Personal Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}how-to-claim-skillsfuture-credit.html" title="How to Apply SkillsFuture Credit">How to Apply SkillsFuture Credit (SFC)</a></li>\r\n',
  '<li><a href="{{store url=''''}}sfc-submission/" title="Submit SFC Claim Evidence">Submit SFC Claim Evidence</a></li>\r\n',
  '<li><a href="{{store url=''''}}psea-submission/" title="Submit PSEA Withdrawal Form">Submit PSEA Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}how-to-register-ibf-course.html" title="How to Register an IBF Course and Apply for IBF-STS Funding">IBF-STS Funding Guide</a></li>\r\n',
  '<li><a href="{{store url=''''}}utap.html" title="NTUC UTAP Funding and AI Tool Subscription">NTUC UTAP Funding &amp', '; AI Tool Subscription</a></li>\r\n',
  '<li><a href="https://utap.ntuc.org.sg/onlineClaim" title="Submit UTAP Claim" target="_blank" rel="noopener">Submit UTAP Claim</a></li>\r\n',
  '<li><a href="https://www.wsg.gov.sg/programmes-and-initiatives/workfare-skills-support-scheme-individuals.html" title="Workfare Skills Support (WSS)" target="_blank" rel="noopener">Workfare Skills Support (WSS) FAQ</a></li>\r\n',
  '<li><a href="{{store url=''''}}class-reschedule.html" title="Class Reschedule Form">Class Reschedule Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}class-withdrawal.html" title="Class Withdrawal Form">Class Withdrawal Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}refund-request.html" title="Refund Request Form">Refund Request Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}course-feedback.html" title="Course Feedback Form">Course Feedback Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}appeal/" title="Assessment Appeal Form">Assessment Appeal Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}how-to-download-swda-soa.html" title="How to Download SWDA SOA">How to Download SWDA SOA</a></li>\r\n',
  '</ul>\r\n</div>\r\n</div>\r\n</div>\r\n\r\n\r\n<div class="grid12-4">\r\n<div class="collapsible mobile-collapsible">\r\n',
  '<h6 class="block-title heading">Company Training Support</h6>\r\n<div class="block-content">\r\n<ul class="bullet">\r\n',
  '<li><a href="{{store url=''''}}sfec.html" title="How to Apply Enhanced SkillsFuture Enterprise Credit (SFEC)">How to Apply Enhanced SFEC</a></li>\r\n',
  '<li><a href="{{store url=''''}}swda-company-form/" title="SWDA Company Form for company-sponsored WSQ and CASL courses">SWDA Company Form</a></li>\r\n',
  '<li><a href="{{store url=''''}}in-house-training.html">Corporate On-Site Training</a></li>\r\n',
  '<li><a href="{{store url=''''}}customised-training.html">Customised Training</a></li>\r\n',
  '<li><a href="{{store url=''''}}course-development-service.html">Course Development</a></li>\r\n',
  '<li><a href="{{store url=''''}}sctp-program-development.html">SCTP Program Development</a></li>\r\n',
  '<li><a href="{{store url=''''}}wpl-development.html">WPL Development</a></li>\r\n',
  '</ul>');

UPDATE cms_block
   SET content = CONCAT(LEFT(content, LOCATE(@h1, content) - 1), @info,
                        SUBSTRING(content, LOCATE('</ul>', content, LOCATE(@h1, content)) + 5)),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND block_id IN (SELECT block_id FROM cms_block_store)
   AND LOCATE(@h1, content) > 0 AND LOCATE(@h2, content) > LOCATE(@h1, content);

UPDATE cms_block
   SET content = CONCAT(LEFT(content, LOCATE(@h2, content) - 1), @support,
                        SUBSTRING(content, LOCATE('</ul>', content, LOCATE(@h3, content)) + 5)),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND block_id IN (SELECT block_id FROM cms_block_store)
   AND LOCATE(@h2, content) > 0 AND LOCATE(@h3, content) > LOCATE(@h2, content);
