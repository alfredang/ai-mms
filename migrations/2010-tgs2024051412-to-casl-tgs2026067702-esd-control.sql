-- 2010: Re-register "WSQ - Electrostatic Discharge (ESD) Control for Lab and Factory Engineers and Managers"
--       (TGS-2024051412) as CASL: TGS-2026067702 (owner request, 17 Dec 2026).
--
-- TGS-2026067702 (TPG-2026122884, approved 20-09-2026) is registered on TPGateway / MySkillsFuture as
-- "Non WSQ", i.e. a CASL course: same funding as WSQ, but no SOA / OpenCert. The storefront still sold the
-- course as WSQ under the OLD code, so a search for TGS-2026067702 landed on the funded-courses page.
-- Converted in place (entity 1078 on SG), WSQ->CASL playbook (1030-1032 shape). PROBED on SG prod first.
--
-- What changes:
--   * sku TGS-2024051412 -> TGS-2026067702 (guarded: new SKU must be free)
--   * name "CASL - ...", url_key / url_path casl-..., meta_title (full rendered CASL shape, seo-meta.md),
--     meta_description + meta_keyword (WSQ -> CASL), cover alt labels + media-gallery label,
--     course_image_url -> new R2 cover with the CASL chip (rendered on SG prod, checked by eye)
--   * badge: WSQ tag -> CASL tag (SFC / PSEA / SFEC / UTAP / Absentee Payroll / MCES kept)
--   * Certification card: the "OpenCerts from SkillsFuture Singapore" (SOA) bullet removed; the
--     Certificate of Achievement bullet stays (bytes = the single-line 885 shape, verified on prod)
--   * the five per-SKU cms_blocks renamed to the new SKU (brochure host fixed to the SG domain; the
--     brochure PDF itself is regenerated on prod after this file)
--   * new course_TGS-2026067702_casl_skills block = the 7 TSC skills MySkillsFuture lists for the code
--   * Funding Validity: 10-12-2026 to 09-12-2028 (TMS support period for TGS-2026067702)
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy 301s
--     flattened to one hop
--   * search redirects: rows on the old URL and both course-code terms -> the new URL; new-title terms added
--
-- Left alone on purpose: description, short_description, whoshouldattend, prerequisite (shared PWM text),
-- trainerprofile, price, categories (already in the funded category 292), schedule options.
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent: @e resolves via either SKU.

SET @e   := (SELECT entity_id FROM catalog_product_entity
              WHERE TRIM(sku) IN ('TGS-2024051412', 'TGS-2026067702') ORDER BY sku = 'TGS-2026067702' DESC LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-electrostatic-discharge-esd-control-for-lab-and-factory-engineers-and-managers.html';
SET @new_slug := 'casl-electrostatic-discharge-esd-control-for-lab-and-factory-engineers-and-managers';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Electrostatic Discharge (ESD) Control for Lab and Factory Engineers and Managers';
SET @new_name  := CONCAT('CASL - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- SKU re-registration
UPDATE catalog_product_entity SET sku = 'TGS-2026067702'
 WHERE entity_id = @e AND sku = 'TGS-2024051412' AND @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT sku FROM catalog_product_entity WHERE sku = 'TGS-2026067702') x);

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% CASL Electrostatic Discharge (ESD) Control Training | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'ESD control training on static charge, HBM, MM and CDM events, grounding and ESD-safe handling. Up to 70% CASL funding; SkillsFuture Credit and UTAP claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2026067702-20261217-134153.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- meta_keyword (TEXT table)
SET @a_mk := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword' AND entity_type_id=@et AND backend_type='text');
UPDATE catalog_product_entity_text
   SET value = 'ESD control course, electrostatic discharge training Singapore, ESD grounding and bonding, ESD protected area, static charge control, CASL ESD control course, SkillsFuture Credit course, UTAP claimable course'
 WHERE entity_id = @e AND attribute_id = @a_mk AND @ok;

-- ---------------------------------------------------------------- Funding Validity (TGS-2026067702)
SET @fv_start := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='news_from_date' AND entity_type_id=@et);
SET @fv_end   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='news_to_date'   AND entity_type_id=@et);
INSERT INTO catalog_product_entity_datetime (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @fv_start, 0, @e, '2026-12-10 00:00:00' FROM DUAL WHERE @ok
ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_product_entity_datetime (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @fv_end, 0, @e, '2028-12-09 00:00:00' FROM DUAL WHERE @ok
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
   SET identifier = REPLACE(identifier, 'TGS-2024051412', 'TGS-2026067702'),
       title      = REPLACE(title, 'TGS-2024051412', 'TGS-2026067702'),
       content    = REPLACE(REPLACE(REPLACE(content, 'TGS-2024051412', 'TGS-2026067702'),
                    'WSQ - Electrostatic Discharge (ESD)', 'CASL - Electrostatic Discharge (ESD)'),
                    'https://ai-mms.tertiaryinfo.tech/media/', 'https://www.tertiarycourses.com.sg/media/'),
       update_time = NOW()
 WHERE identifier LIKE 'course\_TGS-2024051412\_%' AND @ok;

-- Certification card: CASL awards no SOA, so the OpenCerts bullet goes.
UPDATE cms_block
   SET content = REPLACE(content, '<li><strong>OpenCerts from SkillsFuture Singapore</strong> - After passing the assessment(s) and achieving at least 75% attendance, participants will receive a OpenCert (aka Statement of Achievement) from SkillsFuture Singapore, certifying that they have achieved the Competency Standard(s) in the above Skills Framework.</li>', ''),
       update_time = NOW()
 WHERE identifier = 'course_TGS-2026067702_certification' AND content LIKE '%OpenCerts%' AND @ok;

-- CASL Skills card (replaces the TSC card for CASL names): skills as listed on MySkillsFuture.
INSERT INTO cms_block (title, identifier, content, creation_time, update_time, is_active)
SELECT 'Course TGS-2026067702 - CASL Skills', 'course_TGS-2026067702_casl_skills',
       '<ul><li>Electrical Engineering Management</li><li>Electrostatic Discharge Control</li><li>Engineering Problem Solving</li><li>Equipment and Systems Testing</li><li>International Air Transport Association Safety Audit for Ground Operations Implementation</li><li>Practice Evaluation</li><li>Standard Operating Procedures Development</li></ul>',
       NOW(), NOW(), 1
  FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM (SELECT identifier FROM cms_block) x WHERE x.identifier = 'course_TGS-2026067702_casl_skills');
INSERT IGNORE INTO cms_block_store (block_id, store_id)
SELECT block_id, 0 FROM cms_block WHERE identifier = 'course_TGS-2026067702_casl_skills' AND @ok;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_2010_old;
CREATE TEMPORARY TABLE tmp_2010_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_2010_old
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
       '2010: TGS-2024051412 WSQ re-registered as CASL TGS-2026067702'
  FROM tmp_2010_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_2010_old;

-- ---------------------------------------------------------------- search redirects
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE LOWER(TRIM(query_text)) IN ('tgs-2024051412', 'tgs-2026067702') AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'TGS-2026067702' AS q
        UNION ALL SELECT 'CASL - Electrostatic Discharge (ESD) Control for Lab and Factory Engineers and Managers'
        UNION ALL SELECT 'CASL Electrostatic Discharge'
        UNION ALL SELECT 'CASL ESD control') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
