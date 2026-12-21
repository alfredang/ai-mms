-- 2036: Enquiries mega-menu, "SWDA (formerly SSG) Support" column, renamed "Learner Support" (user requests
-- 2026-12-21: correct the form links, organise the column, rename it). Order follows the learner's path:
--   register -> claim and pay -> change a class -> feedback and appeal.
--     1 Register a WSQ Course        6 Class Reschedule Form   (/class-reschedule.html)
--     2 Register an IBF Course       7 Withdrawal Form         (/class-withdrawal.html, migration 2035)
--     3 Claim SkillsFuture Credit    8 Refund Request Form     (/refund-request.html)
--     4 Download SWDA SOA            9 Course Feedback
--     5 Extract CPF Contribution    10 Assessment Appeal Form
-- Labels: "Claim SkillsFuture Claim" -> "Claim SkillsFuture Credit", "Class Reschedule" -> "Class
-- Reschedule Form", "Refund Request" -> "Refund Request Form". URLs (url_key) are unchanged.
-- SG only; each item found by its url_key, each label changed only while it is still the old one.
-- After deploy: "Category Flat Data" indexer + cache flush.

SET @a_uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'url_key');
SET @a_nm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'name');
SET @a_tg := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'umm_cat_target');
SET @p_support := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'support' LIMIT 1);
SET @sg := IF(@mms_instance = 'SG' AND @p_support IS NOT NULL, 1, 0);

UPDATE catalog_category_entity e
  JOIN catalog_category_entity_varchar k ON k.entity_id = e.entity_id AND k.attribute_id = @a_uk AND k.store_id = 0
   SET e.position = CASE k.value
       WHEN 'register-a-wsq-course'           THEN 1
       WHEN 'register-an-ibf-course'          THEN 2
       WHEN 'claim-skillsfuture-claim'        THEN 3
       WHEN 'download-ssg-soa'                THEN 4
       WHEN 'extract-cpf-contribution-report' THEN 5
       WHEN 'class-reschedule-request'        THEN 6
       WHEN 'class-withdrawal-form'           THEN 7
       WHEN 'refund-request'                  THEN 8
       WHEN 'course-feedback'                 THEN 9
       WHEN 'assessment-appeal-form'          THEN 10
       ELSE e.position END
 WHERE @sg = 1 AND e.parent_id = @p_support;

UPDATE catalog_category_entity_varchar v
  JOIN catalog_category_entity e ON e.entity_id = v.entity_id AND e.parent_id = @p_support
   SET v.value = CASE v.value
       WHEN 'Claim SkillsFuture Claim' THEN 'Claim SkillsFuture Credit'
       WHEN 'Class Reschedule'         THEN 'Class Reschedule Form'
       WHEN 'Refund Request'           THEN 'Refund Request Form'
       ELSE v.value END
 WHERE @sg = 1 AND v.attribute_id = @a_nm
   AND v.value IN ('Claim SkillsFuture Claim', 'Class Reschedule', 'Refund Request');

-- No leading slash on Enquiries link targets, as the other items: '/x.html' rendered as '<base>//x.html'.
UPDATE catalog_category_entity_varchar v
   SET v.value = TRIM(LEADING '/' FROM v.value)
 WHERE @sg = 1 AND v.attribute_id = @a_tg AND v.store_id = 0
   AND v.value IN ('/class-reschedule.html', '/class-withdrawal.html', '/sctp-program-development.html', '/wpl-development.html');

-- Column heading (the 'support' category itself; url_key unchanged).
UPDATE catalog_category_entity_varchar
   SET value = 'Learner Support'
 WHERE @sg = 1 AND entity_id = @p_support AND attribute_id = @a_nm AND value = 'SWDA (formerly SSG) Support';
