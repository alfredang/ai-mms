-- 1966: C356 "AI for Network Security" -> "Certified AI Security Professional" (owner request, 30 Nov 2026),
--       the non-WSQ twin of TGS-2023039344 "WSQ - AI for IT Security Professionals" (4 days).
--
-- C356 (entity 356):
--   * name, url_key (new slug certified-ai-security-professional; url_path deleted at every scope so the
--     URL Rewrites indexer regenerates) and an explicit 301 from the old bare slug ai-for-network-security.html
--   * meta_title (plain title; MMD_Seotitle adds the suffix), meta_description (no day count), meta_keyword
--   * short_description + description COPIED from the WSQ parent (non-wsq-courseware-duplication §9), with the
--     course name swapped; the parent text states no day count (checked)
--   * duration 30 (4 days x 7.5 h, 9:30am-5:30pm house figure), sessions 4
--   * price $1400 (4 days x $350/day, owner decision 30 Nov 2026) on EVERY store-scope row
--   * course_image_url -> new branded cover (rendered by MMD_CourseImage_Model_Cover, no funding chips) + labels
--   * cms_block course_C356_funding_and_grant -> points at the WSQ twin (content-only UPDATE; never ->save())
-- TGS-2023039344 (entity 1454): course_image_url -> new branded cover with its six funding chips
--   (WSQ, SkillsFuture Credit, PSEA, SFEC, Absentee Payroll, MCES), replacing the old Azure AZ-500 picture.
--
-- R2 objects (HTTP 200 checked before writing):
--   course-covers/C356-20261130-035042.png, course-covers/TGS-2023039344-20261130-035042.png
-- Slug collision check: 0 rows for certified-ai-security-professional in catalog_product_entity_varchar and
-- core_url_rewrite (local, 30 Nov 2026).
-- Partner-safe: both SKUs exist only on SG; every statement is guarded on @ok. Idempotent: re-runnable.

SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'C356' LIMIT 1);
SET @src := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023039344' LIMIT 1);
SET @ok  := (@sg = 1 AND @e IS NOT NULL AND @src IS NOT NULL);

SET @a_name    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'name');
SET @a_urlkey  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_key');
SET @a_urlpath := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_path');
SET @a_dur     := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'duration');
SET @a_sess    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'sessions');
SET @a_price   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'price');
SET @a_mtitle  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_title');
SET @a_mdesc   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_description');
SET @a_mkey    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_keyword');
SET @a_short   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'short_description');
SET @a_desc    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'description');
SET @a_cover   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'course_image_url');
SET @a_il      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'image_label');
SET @a_sl      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'small_image_label');
SET @a_tl      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'thumbnail_label');

-- 1. Varchar attributes at store 0 (name, url_key, duration, sessions, meta_title, meta_description, cover, labels)
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, v.a, 0, @e, v.val FROM (
          SELECT @a_name   AS a, 'Certified AI Security Professional' AS val
    UNION SELECT @a_urlkey,     'certified-ai-security-professional'
    UNION SELECT @a_dur,        '30'
    UNION SELECT @a_sess,       '4'
    UNION SELECT @a_mtitle,     'Certified AI Security Professional Course'
    UNION SELECT @a_mdesc,      'Certified AI Security Professional: attack and defend a firm with AI on both sides. Prompt injection, guardrails, data exfiltration, AI SOC, hooks and gates, with hands-on labs and simulators.'
    UNION SELECT @a_cover,      'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/C356-20261130-035042.png'
    UNION SELECT @a_il,         'Certified AI Security Professional'
    UNION SELECT @a_sl,         'Certified AI Security Professional'
    UNION SELECT @a_tl,         'Certified AI Security Professional'
) v WHERE @ok AND v.a IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

-- store-scoped overrides would shadow the store-0 values
DELETE FROM catalog_product_entity_varchar
 WHERE @ok AND entity_id = @e AND store_id <> 0
   AND attribute_id IN (@a_name, @a_urlkey, @a_dur, @a_sess, @a_mtitle, @a_mdesc, @a_cover, @a_il, @a_sl, @a_tl);

-- 2. url_path at EVERY scope (the indexer regenerates it) + a 301 for the old bare slug
DELETE FROM catalog_product_entity_varchar WHERE @ok AND entity_id = @e AND attribute_id = @a_urlpath;

DELETE FROM core_url_rewrite
 WHERE @ok AND request_path = 'certified-ai-security-professional.html' AND is_system = 0;

INSERT IGNORE INTO core_url_rewrite
    (store_id, category_id, product_id, id_path, request_path, target_path, is_system, options, description)
SELECT 1, NULL, @e, CONCAT('product/', @e, '/c356-retitle'),
       'ai-for-network-security.html', 'certified-ai-security-professional.html',
       0, 'RP', '1966: C356 retitled AI for Network Security -> Certified AI Security Professional'
  FROM dual
 WHERE @ok AND NOT EXISTS (
       SELECT 1 FROM (SELECT * FROM core_url_rewrite) x
        WHERE x.request_path = 'ai-for-network-security.html' AND x.store_id = 1 AND x.is_system = 0);

-- 3. Text attributes: meta_keyword, and the description + topics copied from the WSQ parent (name swapped)
INSERT INTO catalog_product_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, @a_mkey, 0, @e,
       'certified AI security professional, AI security course, prompt injection, AI guardrails, data exfiltration, AI SOC, AI red teaming, Singapore'
  FROM dual WHERE @ok AND @a_mkey IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_product_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, attribute_id, 0, @e,
       REPLACE(value, 'AI for IT Security Professionals', 'Certified AI Security Professional')
  FROM catalog_product_entity_text
 WHERE @ok AND entity_id = @src AND attribute_id IN (@a_short, @a_desc) AND store_id = 0
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_text
 WHERE @ok AND entity_id = @e AND attribute_id IN (@a_short, @a_desc, @a_mkey) AND store_id <> 0;

-- 4. Price: 4 days x $350/day = $1400 on EVERY store-scope row (a stale per-store override keeps serving the old fee)
UPDATE catalog_product_entity_decimal SET value = 1400.0000
 WHERE @ok AND entity_id = @e AND attribute_id = @a_price;

-- 5. Funding block: no funding of its own; point at the WSQ twin (content-only; NEVER ->save() a cms/block)
UPDATE cms_block
   SET content = '<h2>Funding and Grant Applications</h2>\n<p>No funding is available for this course</p>\n<p>For WSQ funding, please checkout the details at&nbsp;<span style="text-decoration: underline;"><a href="https://www.tertiarycourses.com.sg/wsq-ai-for-it-security-professionals.html" title="WSQ - AI for IT Security Professionals">WSQ - AI for IT Security Professionals</a></span></p>'
 WHERE @ok AND identifier = 'course_C356_funding_and_grant';

-- 6. WSQ twin: replace the old Azure AZ-500 picture with its branded cover
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, @a_cover, 0, @src,
       'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023039344-20261130-035042.png'
  FROM dual WHERE @ok AND @a_cover IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_varchar
 WHERE @ok AND entity_id = @src AND attribute_id = @a_cover AND store_id <> 0;
