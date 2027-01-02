-- 2046: Re-register "WSQ - Certified Lean Six Sigma Black Belt (CLSSBB) Training" (TGS-2024051900) as CASL:
--       TGS-2026068258, course validity 21-12-2026 to 20-12-2027 (owner request, 25 Dec 2026).
--
-- MySkillsFuture lists TGS-2026068258 as "Non WSQ": same title, 40 hours, $2,000. Converted in place
-- (entity 1672 on SG) in the shape of 2010; rows probed on SG prod first.
--   * sku, name "CASL - ...", casl- slug, metas, labels, cover (rendered on SG prod, checked by eye)
--   * badge WSQ -> CASL, the other six kept; OpenCerts bullet removed; CASL Skills card (11 MySkillsFuture skills)
--   * About This Course: opening words only, the rest already equals the owner's text
--   * validity dates + the stored SSG support period: clears the "Funding Expired, Renewal Pending" sign
--   * old URLs 301 to the new slug in one hop; search terms; the C913 funding link
-- The WSQ schedule template (E04) is put back by scripts/maintenance/funding-expiry-run.php --apply.
-- Unchanged: outline, learning outcomes, price, trainers, categories, prerequisite wording.
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent: @e resolves via either SKU.

SET @e   := (SELECT entity_id FROM catalog_product_entity
              WHERE TRIM(sku) IN ('TGS-2024051900', 'TGS-2026068258') ORDER BY sku = 'TGS-2026068258' DESC LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-certified-lean-six-sigma-black-belt-clssbb-training.html';
SET @new_slug := 'casl-certified-lean-six-sigma-black-belt-clssbb-training';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Certified Lean Six Sigma Black Belt (CLSSBB) Training';
SET @new_name  := CONCAT('CASL - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- SKU re-registration
UPDATE catalog_product_entity SET sku = 'TGS-2026068258'
 WHERE entity_id = @e AND sku = 'TGS-2024051900' AND @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT sku FROM catalog_product_entity WHERE sku = 'TGS-2026068258') x);

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% CASL Certified Lean Six Sigma Black Belt (CLSSBB) | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Lean Six Sigma Black Belt training: lead DMAIC projects, write project charters, analyse data. Up to 70% CASL funding; SkillsFuture Credit and UTAP claimable.'
         ELSE @new_title END
 WHERE v.entity_id = @e AND @ok
   AND a.attribute_code IN ('name','url_key','url_path','meta_title','meta_description',
                            'image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_title
 WHERE m.entity_id = @e AND @ok;

SET @a_ciu := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='course_image_url' AND entity_type_id=@et);
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2026068258-20261225-073535.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- meta_keyword (TEXT table)
SET @a_mk := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword' AND entity_type_id=@et AND backend_type='text');
UPDATE catalog_product_entity_text
   SET value = 'Lean Six Sigma Black Belt course, Six Sigma Black Belt training Singapore, CLSSBB, DMAIC, project charter, SIPOC and VOC, CASL Lean Six Sigma course, SkillsFuture Credit course, UTAP claimable course'
 WHERE entity_id = @e AND attribute_id = @a_mk AND @ok;

-- ---------------------------------------------------------------- Funding Validity (TGS-2026068258)
SET @fv_start := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='news_from_date' AND entity_type_id=@et);
SET @fv_end   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='news_to_date'   AND entity_type_id=@et);
INSERT INTO catalog_product_entity_datetime (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @fv_start, 0, @e, '2026-12-21 00:00:00' FROM DUAL WHERE @ok
ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_product_entity_datetime (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @fv_end, 0, @e, '2027-12-20 00:00:00' FROM DUAL WHERE @ok
ON DUPLICATE KEY UPDATE value = VALUES(value);

-- ---------------------------------------------------------------- badge: WSQ -> CASL
SET @casl := (SELECT tag_id FROM tag WHERE name = 'CASL' LIMIT 1);
SET @wsq  := (SELECT tag_id FROM tag WHERE name = 'WSQ'  LIMIT 1);
INSERT INTO tag_relation (tag_id, customer_id, product_id, store_id, active, created_at)
SELECT @casl, NULL, @e, @sid, 1, NOW() FROM DUAL
 WHERE @ok AND @casl IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM (SELECT tag_id, product_id FROM tag_relation) x WHERE x.tag_id = @casl AND x.product_id = @e);
DELETE FROM tag_relation WHERE tag_id = @wsq AND product_id = @e AND @ok AND @casl IS NOT NULL;

-- ---------------------------------------------------------------- per-SKU cms_blocks
UPDATE cms_block
   SET identifier = REPLACE(identifier, 'TGS-2024051900', 'TGS-2026068258'),
       title      = REPLACE(title, 'TGS-2024051900', 'TGS-2026068258'),
       content    = REPLACE(REPLACE(REPLACE(content, 'TGS-2024051900', 'TGS-2026068258'),
                    'WSQ - Certified Lean Six Sigma Black Belt', 'CASL - Certified Lean Six Sigma Black Belt'),
                    'https://ai-mms.tertiaryinfo.tech/media/', 'https://www.tertiarycourses.com.sg/media/'),
       update_time = NOW()
 WHERE identifier LIKE 'course\_TGS-2024051900\_%' AND @ok;

-- Certification card: CASL awards no SOA, so the OpenCerts bullet goes.
UPDATE cms_block
   SET content = REPLACE(content, '<li><strong>OpenCerts from SkillsFuture Singapore</strong> - After passing the assessment(s) and achieving at least 75% attendance, participants will receive a OpenCert (aka Statement of Achievement) from SkillsFuture Singapore, certifying that they have achieved the Competency Standard(s) in the above Skills Framework.</li>', ''),
       update_time = NOW()
 WHERE identifier = 'course_TGS-2026068258_certification' AND content LIKE '%OpenCerts%' AND @ok;

-- CASL Skills card (replaces the TSC card for CASL names): skills as listed on MySkillsFuture.
INSERT INTO cms_block (title, identifier, content, creation_time, update_time, is_active)
SELECT 'Course TGS-2026068258 - CASL Skills', 'course_TGS-2026068258_casl_skills',
       '<ul><li>Automation Process Control</li><li>Business Process Re-Engineering</li><li>Control System Programming</li><li>Data Collection and Analysis</li><li>Engagement Quality Control</li><li>Organisational Design</li><li>Process Control</li><li>Process Improvement</li><li>Process Modelling</li><li>Productivity Optimisation for Food and Beverages Operations</li><li>Project After Action Review</li></ul>',
       NOW(), NOW(), 1
  FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM (SELECT identifier FROM cms_block) x WHERE x.identifier = 'course_TGS-2026068258_casl_skills');
INSERT IGNORE INTO cms_block_store (block_id, store_id)
SELECT block_id, 0 FROM cms_block WHERE identifier = 'course_TGS-2026068258_casl_skills' AND @ok;

-- ---------------------------------------------------------------- About This Course (owner's text) + appeal link
UPDATE catalog_product_entity_text t
  JOIN eav_attribute a ON a.attribute_id = t.attribute_id AND a.entity_type_id = @et AND a.attribute_code = 'short_description'
   SET t.value = REPLACE(t.value,
         '<p>The WSQ Certified <strong>Lean Six Sigma Black Belt</strong> (<strong>CLSSBB</strong>) Training course equips',
         '<p>This Certified <strong>Lean Six Sigma Black Belt</strong> (<strong>CLSSBB</strong>) Training course equips')
 WHERE t.entity_id = @e AND @ok;
UPDATE catalog_product_entity_text t
  JOIN eav_attribute a ON a.attribute_id = t.attribute_id AND a.entity_type_id = @et AND a.attribute_code = 'prerequisite'
   SET t.value = REPLACE(t.value, 'TGS-2024051900', 'TGS-2026068258')
 WHERE t.entity_id = @e AND @ok;

-- ---------------------------------------------------------------- SSG support period stored for the storefront
-- isFundingExpired() and the Funding Validity card read this row before the course's own dates, so the old
-- code's period is what showed "Funding Expired, Renewal Pending". No run is published for the new code yet.
UPDATE mmd_course_availability
   SET course_code = 'TGS-2026068258', ssg_course_code = 'TGS-2026068258',
       availability_status = 'no_public_run',
       availability_reason = 'Renewed as CASL TGS-2026068258; SSG support 2026-12-21 to 2027-12-20.',
       support_from = '2026-12-21', support_to = '2027-12-20', has_future_run = 0
 WHERE product_id = @e AND ssg_course_code = 'TGS-2024051900' AND @ok;

-- ---------------------------------------------------------------- non-WSQ twin C913: funding link
UPDATE cms_block
   SET content = REPLACE(REPLACE(REPLACE(content, '/wsq-certified-lean-six-sigma-black-belt-clssbb-training.html', '/casl-certified-lean-six-sigma-black-belt-clssbb-training.html'),
                 'For WSQ funding, please', 'For CASL funding, please'),
                 'WSQ - Certified Lean Six Sigma Black Belt', 'CASL - Certified Lean Six Sigma Black Belt'),
       update_time = NOW()
 WHERE identifier = 'course_C913_funding_and_grant' AND content LIKE '%/wsq-certified-lean-six-sigma-black-belt-clssbb-training.html%' AND @ok;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_2046_old;
CREATE TEMPORARY TABLE tmp_2046_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_2046_old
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
       '2046: TGS-2024051900 WSQ re-registered as CASL TGS-2026068258'
  FROM tmp_2046_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_2046_old;

-- ---------------------------------------------------------------- search redirects
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE LOWER(TRIM(query_text)) IN ('tgs-2024051412', 'tgs-2026067702') AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'TGS-2026068258' AS q
        UNION ALL SELECT 'CASL - Certified Lean Six Sigma Black Belt (CLSSBB) Training'
        UNION ALL SELECT 'CASL Certified Lean Six Sigma Black Belt'
        UNION ALL SELECT 'CASL Six Sigma Black Belt') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
