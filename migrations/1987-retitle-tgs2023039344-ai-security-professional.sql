-- 1987: TGS-2023039344 "WSQ - AI for IT Security Professionals" -> "WSQ - AI Security Professional"
--       (owner request, 8 Dec 2026)
--
-- RETITLE in place (entity 1454), not a repurpose: the subject is unchanged. PROBED on SG prod before
-- writing. The TSC stays Security Administration ICT-OUS-3012-1.1 and the supplied LO1-LO4 are
-- byte-identical to the live learning_outcomes block, so these are LEFT ALONE on purpose:
-- learning_outcomes / skills_framework / certification / funding / brochure cms_blocks, the six funding
-- tags, price, duration (32h / 4 sessions), schedule options, prerequisite, all 14 categories, up-sells
-- and related links.
--   * name (keeps the "WSQ - " prefix), url_key / url_path (wsq-ai-for-it-security-professionals ->
--     wsq-ai-security-professional; the twin C356 owns certified-ai-security-professional, no clash)
--   * SEO for "AI Security" / "AI Security Professional": meta_title (full rendered shape, seo-meta.md),
--     meta_description (150 chars, funding line from the badges: SkillsFuture Credit, no UTAP),
--     meta_keyword
--   * cover alt labels + media-gallery label (plain title, the shape they had)
--   * course_image_url -> new R2 cover, same 6 badges:
--     course-covers/TGS-2023039344-20261208-140945.png (151896 bytes, HTTP 200 checked)
--   * short_description (the supplied About; the closing internal-link paragraph is kept)
--   * description (the supplied 4 topics + LSN_DATA marker; the old subsecs were empty)
--   * trainerprofile: the course title inside the five course paragraphs only
--   * the two category descriptions that list the course by name (AI Security Series, IT security hub)
--   * URL rewrites: system rows renamed in place (mig 1620 pattern); every old path 301s to the new bare
--     slug; legacy 301s flattened to one hop
--   * twin C356 "Certified AI Security Professional" Funding block -> new name + URL
--   * search redirects: the course code and the old-title terms -> new page; "AI for IT Security" ->
--     the course of that exact name (TGS-2024048311), which it had missed; new terms for
--     "AI Security Professional". "ai security" stays on the AI Security Series category (the hub).
--
-- Not touched: the brochure PDF (still carries the old title; regenerated separately), learner reviews.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023039344' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old_slug  := 'wsq-ai-for-it-security-professionals';
SET @new_slug  := 'wsq-ai-security-professional';
SET @old := CONCAT(@old_slug, '.html');
SET @new := CONCAT(@new_slug, '.html');
SET @old_title := 'AI for IT Security Professionals';
SET @new_title := 'AI Security Professional';
SET @new_name  := 'WSQ - AI Security Professional';

-- ---------------------------------------------------------------- varchar attrs
SET @a_name  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='name'             AND entity_type_id=@et);
SET @a_url   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_key'          AND entity_type_id=@et);
SET @a_upath := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_path'         AND entity_type_id=@et);
SET @a_mt    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_title'       AND entity_type_id=@et);
SET @a_md    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_description' AND entity_type_id=@et AND backend_type='varchar');
SET @a_ciu   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='course_image_url' AND entity_type_id=@et);

UPDATE catalog_product_entity_varchar SET value = @new_name
 WHERE attribute_id = @a_name AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new_slug
 WHERE attribute_id = @a_url AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new
 WHERE attribute_id = @a_upath AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar
   SET value = 'Funded up to 70% WSQ AI Security Professional Course | Tertiary Courses Singapore'
 WHERE attribute_id = @a_mt AND entity_id = @e AND @ok;

-- varchar(255): 150 chars.
UPDATE catalog_product_entity_varchar
   SET value = 'AI Security Professional course: AI threat detection, LLM guardrails and red and blue team labs. Up to 70% WSQ funding; SkillsFuture Credit claimable.'
 WHERE attribute_id = @a_md AND entity_id = @e AND @ok;

-- Cover alt text keeps the shape it had: the plain title.
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   SET v.value = @new_title
 WHERE v.entity_id = @e AND @ok AND a.entity_type_id = @et
   AND a.attribute_code IN ('image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_title
 WHERE m.entity_id = @e AND @ok;

INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @a_ciu, 0, @e,
       'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023039344-20261208-140945.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et AND backend_type='text');
SET @a_sd   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_desc := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='description'       AND entity_type_id=@et);
SET @a_tp   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text
   SET value = 'AI security course, AI Security Professional course, AI security training Singapore, AI threat detection, LLM security and prompt injection, AI agent security guardrails, WSQ AI security course, SkillsFuture Credit course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<p><strong>AI Security Professional</strong> is a comprehensive four-day course designed to equip IT and cybersecurity professionals with practical skills in leveraging Artificial Intelligence (AI) for cybersecurity operations while securing AI-powered applications and autonomous agents against emerging threats.</p>',
     '<p>Participants will explore how AI transforms offensive and defensive cybersecurity, covering AI-powered threat detection, security administration, network security, cloud security and incident response. The course also addresses emerging <strong>AI security</strong> risks, including prompt injection, data exfiltration, excessive agent permissions and vulnerabilities in Large Language Models (LLMs).</p>',
     '<p>Through hands-on exercises, participants will engage in simulated Red Team and Blue Team scenarios within a controlled enterprise environment. They will apply AI tools for security monitoring, threat analysis, vulnerability assessment and incident investigation, while implementing security guardrails, role-based access controls (RBAC) and secure AI agent operations (AgentOps).</p>',
     '<p>Featuring 24 practical labs, four AI vibe-coding projects and an interactive browser-based security lab simulator, participants will develop practical capabilities in building, testing and implementing AI security controls.</p>',
     '<p>By the end of the course, participants will be equipped to strengthen enterprise cybersecurity capabilities, mitigate AI-related security risks and support the secure and responsible deployment of generative AI and autonomous AI agents within organisations.</p>\n',
     '<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/ai-security-series.html">AI security training</a>.</p>')
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same four topics.
UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<!-- LSN_DATA: [',
       '{"title":"Topic 1: AI-Assisted Security Programme Administration and System Update Management","subsecs":[]},',
       '{"title":"Topic 2: AI-Powered System Administration, Network and Device Security","subsecs":[]},',
       '{"title":"Topic 3: AI-Assisted Security Troubleshooting, Guardrails and User Access Management","subsecs":[]},',
       '{"title":"Topic 4: AI-Powered Access Control, Security Monitoring and Incident Investigation","subsecs":[]}] -->\n',
     '<p><strong>Topic 1: AI-Assisted Security Programme Administration and System Update Management</strong></p>\n',
     '<p><strong>Topic 2: AI-Powered System Administration, Network and Device Security</strong></p>\n',
     '<p><strong>Topic 3: AI-Assisted Security Troubleshooting, Guardrails and User Access Management</strong></p>\n',
     '<p><strong>Topic 4: AI-Powered Access Control, Security Monitoring and Incident Investigation</strong></p>\n')
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- The course title inside the five trainer paragraphs; everything else in the bios stays.
UPDATE catalog_product_entity_text
   SET value = REPLACE(value, @old_title, @new_title)
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- category descriptions listing the course
UPDATE catalog_category_entity_text
   SET value = REPLACE(value, CONCAT('<li>', @old_title, '</li>'), CONCAT('<li>', @new_title, '</li>'))
 WHERE @ok AND value LIKE CONCAT('%<li>', @old_title, '</li>%');

-- ---------------------------------------------------------------- twin C356 funding link
UPDATE cms_block
   SET content = REPLACE(REPLACE(content,
       CONCAT('https://www.tertiarycourses.com.sg/', @old),
       CONCAT('https://www.tertiarycourses.com.sg/', @new)),
       CONCAT('WSQ - ', @old_title), @new_name),
       update_time = NOW()
 WHERE identifier = 'course_C356_funding_and_grant' AND @ok
   AND content LIKE CONCAT('%', @old_title, '%');

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_1454_old;
CREATE TEMPORARY TABLE tmp_1454_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1454_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- Free the new paths of any non-system squatter, then rename system rows in place.
DELETE FROM core_url_rewrite
 WHERE is_system = 0 AND @ok
   AND (request_path = @new OR request_path LIKE CONCAT('%/', @new));

UPDATE core_url_rewrite
   SET request_path = CONCAT(LEFT(request_path, CHAR_LENGTH(request_path) - CHAR_LENGTH(@old)), @new)
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- Legacy 301s that pointed at any old-slug path -> the new bare slug (one hop).
UPDATE core_url_rewrite
   SET target_path = @new
 WHERE options = 'RP' AND is_system = 0 AND @ok
   AND (target_path = @old OR target_path LIKE CONCAT('%/', @old));

-- Every old system path 301s to the new bare slug.
INSERT IGNORE INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options, description)
SELECT o.store_id, CONCAT('manual-301-', MD5(o.request_path), '-', o.store_id), o.request_path, @new, 0, 'RP',
       'TGS-2023039344 retitled: AI for IT Security Professionals -> AI Security Professional'
  FROM tmp_1454_old o;

DROP TEMPORARY TABLE IF EXISTS tmp_1454_old;

-- ---------------------------------------------------------------- search redirects
SET @old_url := CONCAT('https://www.tertiarycourses.com.sg/', @old);
SET @new_url := CONCAT('https://www.tertiarycourses.com.sg/', @new);

-- "AI for IT Security" is the exact name of TGS-2024048311; it had landed on this course.
UPDATE catalogsearch_query
   SET redirect = 'https://www.tertiarycourses.com.sg/wsq-ai-for-it-security.html'
 WHERE redirect = @old_url AND @ok AND LOWER(TRIM(query_text)) = 'ai for it security';

-- The course code and the old-title terms follow the course.
UPDATE catalogsearch_query
   SET redirect = @new_url
 WHERE redirect = @old_url AND @ok;

-- New-title terms. Existing rows are repointed; missing ones are added.
UPDATE catalogsearch_query
   SET redirect = @new_url, num_results = 1, is_processed = 1
 WHERE @ok AND store_id = @sid AND NOT (redirect <=> @new_url)
   AND LOWER(TRIM(query_text)) IN ('ai security professional', 'ai security professionals',
                                   'ai security professional course', 'wsq ai security professional');

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, @new_url, @sid, 1, 1, 1, NOW()
  FROM (SELECT 'AI Security Professional' AS q
        UNION ALL SELECT 'AI Security Professionals'
        UNION ALL SELECT 'AI Security Professional Course'
        UNION ALL SELECT 'WSQ AI Security Professional') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
