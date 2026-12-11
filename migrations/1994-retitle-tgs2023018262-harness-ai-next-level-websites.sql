-- 1994: TGS-2023018262 "WSQ - Build Your Online Presence and Website with Wix for Beginners"
--       -> "WSQ - Harness AI To Build Next-Level Websites" (owner request, 11 Dec 2026)
--
-- TITLE, COVER AND URL ONLY (entity 1093). PROBED on SG prod before writing. The owner supplied no new
-- outline, and MySkillsFuture still lists the Wix title, so everything that describes the content is LEFT
-- ALONE: learning outcomes, topics / LSN_DATA, skills framework, certification, funding, brochure, software
-- list, trainers, job roles, meta_description, meta_keyword, categories, price and schedule.
--   * name (keeps the "WSQ - " prefix), url_key / url_path, meta_title (full rendered shape, seo-meta.md)
--   * image / gallery labels, course_image_url -> new R2 cover with the same 7 badges
--   * the old title where it is quoted: the About opening line, category 17 description, blog post 242
--     (which also links the old URL)
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy 301s
--     flattened to one hop (model: 1987-retitle-tgs2023039344)
--   * search redirects: existing terms follow the course, new-title terms added
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023018262' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old_slug  := 'wsq-build-your-online-presence-and-website-with-wix-for-beginners';
SET @new_slug  := 'wsq-harness-ai-to-build-next-level-websites';
SET @old := CONCAT(@old_slug, '.html');
SET @new := CONCAT(@new_slug, '.html');
SET @old_title := 'Build Your Online Presence and Website with Wix for Beginners';
SET @new_title := 'Harness AI To Build Next-Level Websites';
SET @new_name  := CONCAT('WSQ - ', @new_title);

-- ---------------------------------------------------------------- varchar attrs
SET @a_name  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='name'             AND entity_type_id=@et);
SET @a_url   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_key'          AND entity_type_id=@et);
SET @a_upath := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_path'         AND entity_type_id=@et);
SET @a_mt    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_title'       AND entity_type_id=@et);
SET @a_ciu   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='course_image_url' AND entity_type_id=@et);
SET @a_sd    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);

UPDATE catalog_product_entity_varchar SET value = @new_name
 WHERE attribute_id = @a_name AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new_slug
 WHERE attribute_id = @a_url AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new
 WHERE attribute_id = @a_upath AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar
   SET value = 'Funded up to 70% WSQ Harness AI To Build Next-Level Websites | Tertiary Courses Singapore'
 WHERE attribute_id = @a_mt AND entity_id = @e AND @ok;

-- Labels keep the shape each had: "WSQ - <title>" on the attributes, the plain title on the gallery row.
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   SET v.value = @new_name
 WHERE v.entity_id = @e AND @ok AND a.entity_type_id = @et
   AND a.attribute_code IN ('image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_title
 WHERE m.entity_id = @e AND @ok;

INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023018262-20261211-140341.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- the old title where it is quoted
UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<strong>Build Your Online Presence and Website</strong> with Wix for Beginners course',
       CONCAT('<strong>', @new_title, '</strong> course'))
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

UPDATE catalog_category_entity_text
   SET value = REPLACE(value, @old_title, @new_title)
 WHERE @ok AND value LIKE CONCAT('%', @old_title, '%');

UPDATE mmd_blog_post
   SET content = REPLACE(REPLACE(content, @old_title, @new_title), @old, @new)
 WHERE @ok AND (content LIKE CONCAT('%', @old_title, '%') OR content LIKE CONCAT('%', @old, '%'));

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_1093_old;
CREATE TEMPORARY TABLE tmp_1093_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1093_old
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
       'TGS-2023018262 retitled: Wix for Beginners -> Harness AI To Build Next-Level Websites'
  FROM tmp_1093_old o;

DROP TEMPORARY TABLE IF EXISTS tmp_1093_old;

-- ---------------------------------------------------------------- search redirects
SET @old_url := CONCAT('https://www.tertiarycourses.com.sg/', @old);
SET @new_url := CONCAT('https://www.tertiarycourses.com.sg/', @new);

UPDATE catalogsearch_query
   SET redirect = @new_url
 WHERE redirect = @old_url AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, @new_url, @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Harness AI To Build Next-Level Websites' AS q
        UNION ALL SELECT 'WSQ Harness AI To Build Next-Level Websites'
        UNION ALL SELECT 'Next-Level Websites') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
