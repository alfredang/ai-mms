-- 2041: the last Google Forms on SG become internal forms or links to them (user request 2026-12-21; rule of
-- 2026-12-20: no Google Forms on SG / MY / GH). 2037 and 2039 already did the IBF form and the footer menus.
--   * /workplace-learning.html: the "Workplace Learning Application" Google link -> /wpl-development.html (MMD_Wpl).
--   * cms block classroom-enquiry (landing page of category 173, renamed Classroom Rental after deploy): the
--     Google Form iframe -> the Woodlands classrooms and the internal form mmd_corporate/classroom-form.phtml
--     (corporate/index/classroom: mmd_corporate_lead source 'classroom-rental' + lead mail).
--   * cms blocks trainer-application / group-training / course-feedback / course-development (on no page any
--     more): the Google iframe -> a link to the internal form's page.
--   * the Ghana / Nigeria / Bhutan footer copies (block_footer_row2_column5 on no store) and the MY-only pages
--     23 / 31 / 66 left in this DB on no store: Google links -> internal pages.
--   * 246 TGS- course Prerequisite texts: the old "Candidates Appeal Form" Google link -> /appeal/?course=<SKU>.
-- SG only (@mms_instance). Each statement only while the Google link is still there: idempotent, and an
-- edited copy is left alone.

-- /workplace-learning.html
UPDATE cms_page
   SET content = REPLACE(REPLACE(content,
       '<p><a href="https://forms.gle/hnSAVN7sxksJEWEc7" title="Workplace Learning Consultancy" target="_blank">https://forms.gle/hnSAVN7sxksJEWEc7</a></p>',
       '<p><a href="{{store url=''''}}wpl-development.html" title="Workplace Learning Project Application">Apply for a workplace learning project</a></p>'),
       'please fill up the workplace leanring project applicatoin form below',
       'please fill up our workplace learning project application form'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'workplace-learning.html'
   AND content LIKE '%forms.gle/hnSAVN7sxksJEWEc7%';

-- Classroom rental landing block (category 173)
UPDATE cms_block
   SET content = CONCAT(
       '<p>We have 5 classrooms for rent at 12 Woodlands Square, #07-85/86/87, Woods Square Tower 1, Singapore 737715, a 5-minute walk from Woodlands (NS9) MRT station. The venue is disabled-friendly. Fill up the enquiry form below and we will confirm the classroom availability with you.</p>\n',
       '<ul class="bullet">\n',
       '<li><strong>Classroom 1:</strong> tables and chairs for up to 24 pax, 75-inch TV, 1 Gbps Wi-Fi, whiteboard, light refreshments available</li>\n',
       '<li><strong>Classroom 2:</strong> tables and chairs for up to 14 pax, 65-inch TV, 1 Gbps Wi-Fi, whiteboard, light refreshments available</li>\n',
       '<li><strong>Classroom 3:</strong> tables and chairs for up to 14 pax, 65-inch TV, 1 Gbps Wi-Fi, whiteboard, light refreshments available</li>\n',
       '<li><strong>Classroom 4:</strong> tables and chairs for up to 14 pax, 65-inch TV, 1 Gbps Wi-Fi, whiteboard, light refreshments available</li>\n',
       '<li><strong>Classroom 5:</strong> tables and chairs for up to 14 pax, 65-inch TV, 1 Gbps Wi-Fi, whiteboard, light refreshments available</li>\n',
       '</ul>\n',
       '{{block type="core/template" template="mmd_corporate/classroom-form.phtml"}}'),
       title = 'Singapore Classroom Rental Enquiry', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'classroom-enquiry'
   AND content LIKE '%docs.google.com/forms%';

-- Blocks on no page any more: link the internal form instead of the Google iframe
UPDATE cms_block
   SET content = '<p>Please apply with our <a href="{{store url=''''}}trainer-application.html">Trainer Application form</a>.</p>', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'trainer-application' AND content LIKE '%docs.google.com/forms%';

UPDATE cms_block
   SET content = '<p>Please send us your request with our <a href="{{store url=''''}}in-house-training.html">Corporate Training enquiry form</a>.</p>', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'group-training' AND content LIKE '%docs.google.com/forms%';

UPDATE cms_block
   SET content = '<p>Please share your feedback with our <a href="{{store url=''''}}course-feedback.html">Course Feedback form</a>.</p>', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'course-feedback' AND content LIKE '%docs.google.com/forms%';

UPDATE cms_block
   SET content = CONCAT(LEFT(content, LOCATE('<p><iframe', content) - 1),
       '<p>Send us your request with our <a href="{{store url=''''}}course-development-service.html">Course Development enquiry form</a>.</p>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'course-development'
   AND content LIKE '%docs.google.com/forms%' AND LOCATE('<p><iframe', content) > 0;

-- Footer copies of the retired Ghana / Nigeria / Bhutan stores (on no store in this DB)
UPDATE cms_block
   SET content = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(content,
       'https://docs.google.com/forms/d/e/1FAIpQLScet98x3WyouqxNOHwACZNqf3oB8OgWfyD1RPPktbiUpaFJ9A/viewform', '{{store url=''''}}in-house-training.html'),
       'https://docs.google.com/forms/d/e/1FAIpQLSdADKm0PGZJOUyWPr8S__U_9NLHhQ1aDjo2OvVBaFKEkVqYBg/viewform', '{{store url=''''}}franchising-application.html'),
       'https://docs.google.com/forms/d/e/1FAIpQLSfV40d1mp9WS8GeUwz2XM0yar5KY-nW9gSiZY2QNffqcvKh9A/viewform', '{{store url=''''}}trainer-application.html'),
       'https://docs.google.com/forms/d/e/1FAIpQLSedJX3Mj3CWrlkiAy2Ppgv6W9ZLjcSfnZuOnAF-1aOJQmnzRA/viewform', '{{store url=''affiliate/account/apply''}}'),
       'https://docs.google.com/forms/d/e/1FAIpQLSdFhffKwLa9WvHGkVHx6Kol6OaY7p-if4HBSeYL26L9g9E6PQ/viewform', '{{store url=''''}}course-feedback.html'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND content LIKE '%docs.google.com/forms%';

-- MY-only pages left in this DB on no store
UPDATE cms_page
   SET content = REPLACE(content,
       '<p><a href="https://forms.gle/nTzhCRMgpeXEfz9T8" title="Affiliate sign up form Malaysia" target="_blank">https://forms.gle/nTzhCRMgpeXEfz9T8</a></p>',
       '<p><a href="{{store url=''affiliate/account/apply''}}" title="Affiliate application">Apply to become an affiliate</a></p>'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'affiliate-application-malaysia.html'
   AND content LIKE '%forms.gle/nTzhCRMgpeXEfz9T8%';

UPDATE cms_page
   SET content = '<p>For enquiries about this course, please <a href="{{store url=''contacts''}}">contact us</a>.</p>', update_time = NOW()
 WHERE @mms_instance = 'SG'
   AND identifier IN ('html-css-workshop-registration.html', 'ms-craft-effective-prompt-microsoft-copilot.html')
   AND content LIKE '%docs.google.com/forms%' AND content NOT LIKE '%<h%';

-- TGS- course Prerequisite texts: appeal link -> the internal appeal form for that course
SET @a_pre := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'prerequisite');

UPDATE catalog_product_entity_text t
  JOIN catalog_product_entity e ON e.entity_id = t.entity_id
   SET t.value = REPLACE(t.value,
       'https://docs.google.com/forms/u/1/d/e/1FAIpQLSf8CcVv_ITUOWE75kV6H7dCaJ5-skqcdfpqSV-Bmn8Pjdx4pg/viewform?usp=send_form',
       CONCAT('https://www.tertiarycourses.com.sg/appeal/?course=', e.sku))
 WHERE @mms_instance = 'SG' AND t.attribute_id = @a_pre
   AND t.value LIKE '%1FAIpQLSf8CcVv_ITUOWE75kV6H7dCaJ5-skqcdfpqSV-Bmn8Pjdx4pg%';
