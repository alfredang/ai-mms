-- 1986: "n8n AI Series" under AI Courses, right after Gemini AI Series.
--
-- Reuses the existing n8n category (url_key n8n-ai-automations-courses, "n8n AI
-- Automations"), which was hidden from the menu and nested under Agentic AI
-- Series:
--   - move it under AI Courses (parent of Gemini AI Series), position Gemini + 1
--   - rename to "n8n AI Series", include in menu, keep it active
--   - URL stays n8n-ai-automations-courses.html (it already ranks; no 301 needed)
--   - new description + meta for "n8n training" / "n8n training in Singapore",
--     "n8n", "RAG", "n8n chatbot" and "n8n RAG chatbot";
--     the banner image is kept; the store-scoped description copy is dropped so
--     it cannot shadow the store-0 text
--   - layout override removed so it renders like the other Series pages
--   - membership unchanged (14 n8n-based courses, every one also a direct member
--     of Agentic AI Series, so that page loses nothing). Funded order: the three
--     n8n-titled WSQ courses first, then the other funded courses; non-WSQ A-Z.
--
-- SG-ONLY (partner category trees differ). Idempotent.
-- Post-apply: Category Flat Data reindex, then cache flush.

SET @ok := IF(IFNULL(@mms_instance, 'SG') = 'SG', 1, 0);

SET @cat := IF(@ok = 1, (
  SELECT v.entity_id FROM catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   AND a.entity_type_id = 3 AND a.attribute_code = 'url_key'
  WHERE v.store_id = 0 AND v.value = 'n8n-ai-automations-courses' LIMIT 1), NULL);

SET @gemini := (
  SELECT v.entity_id FROM catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   AND a.entity_type_id = 3 AND a.attribute_code = 'url_key'
  WHERE v.store_id = 0 AND v.value = 'gemini-ai-series' LIMIT 1);
SET @cat := IF(@gemini IS NULL, NULL, @cat);

SET @parent := (SELECT parent_id FROM catalog_category_entity WHERE entity_id = @gemini);
SET @parentpath := (SELECT path FROM catalog_category_entity WHERE entity_id = @parent);
SET @newpos := (SELECT position + 1 FROM catalog_category_entity WHERE entity_id = @gemini);

SET @oldparent := (SELECT parent_id FROM catalog_category_entity WHERE entity_id = @cat);
SET @oldpath := (SELECT path FROM catalog_category_entity WHERE entity_id = @cat);
SET @needs_move := IF(@cat IS NOT NULL AND @parent IS NOT NULL AND @oldparent <> @parent, 1, 0);

SET @a_name := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'name');
SET @a_urlpath := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'url_path');
SET @a_active := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'is_active');
SET @a_menu := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'include_in_menu');
SET @a_metatitle := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'meta_title');
SET @a_metadesc := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'meta_description');
SET @a_metakey := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'meta_keywords');
SET @a_desc := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'description');
SET @a_layout := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'page_layout');

-- ---------------------------------------------------------------------------
-- 1) Tree move: out of Agentic AI Series, into AI Courses after Gemini.
-- ---------------------------------------------------------------------------

UPDATE catalog_category_entity
SET position = position + 1
WHERE @needs_move = 1
  AND parent_id = @parent
  AND position >= @newpos
  AND entity_id <> @cat;

UPDATE catalog_category_entity
SET children_count = children_count - 1
WHERE @needs_move = 1
  AND FIND_IN_SET(entity_id, REPLACE(@oldpath, '/', ','))
  AND entity_id <> @cat
  AND NOT FIND_IN_SET(entity_id, REPLACE(@parentpath, '/', ','));

UPDATE catalog_category_entity
SET children_count = children_count + 1
WHERE @needs_move = 1
  AND FIND_IN_SET(entity_id, REPLACE(@parentpath, '/', ','))
  AND NOT FIND_IN_SET(entity_id, REPLACE(@oldpath, '/', ','));

UPDATE catalog_category_entity
SET parent_id = @parent,
    path = CONCAT(@parentpath, '/', entity_id),
    level = (LENGTH(@parentpath) - LENGTH(REPLACE(@parentpath, '/', ''))) + 1,
    position = @newpos
WHERE @needs_move = 1
  AND entity_id = @cat;

-- ---------------------------------------------------------------------------
-- 2) Attributes: rename, menu, SEO copy.
-- ---------------------------------------------------------------------------

DELETE FROM catalog_category_entity_varchar
WHERE @cat IS NOT NULL AND entity_id = @cat AND store_id <> 0
  AND attribute_id IN (@a_name, @a_metatitle);

DELETE FROM catalog_category_entity_text
WHERE @cat IS NOT NULL AND entity_id = @cat AND store_id <> 0
  AND attribute_id IN (@a_desc, @a_metadesc, @a_metakey);

DELETE FROM catalog_category_entity_int
WHERE @cat IS NOT NULL AND entity_id = @cat AND store_id <> 0
  AND attribute_id IN (@a_active, @a_menu);

DELETE FROM catalog_category_entity_varchar
WHERE @cat IS NOT NULL AND entity_id = @cat AND attribute_id = @a_layout;

UPDATE catalog_category_entity_varchar
SET value = 'n8n-ai-automations-courses.html'
WHERE @cat IS NOT NULL AND entity_id = @cat AND attribute_id = @a_urlpath;

INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_name, 0, @cat, 'n8n AI Series'
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_metatitle, 0, @cat, 'n8n Training in Singapore - n8n RAG Chatbot Courses'
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_desc, 0, @cat, '<p class="category-image"><img src="https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/catalog/category/sg-catalog-282-banner-20261013.jpg" alt="n8n training in Singapore - n8n RAG chatbot and AI agent courses" style="width:100%;height:auto;" /></p><p>Looking for <strong>n8n training in Singapore</strong>? n8n is an open-source workflow automation platform that connects your apps, data and AI models on one visual canvas, so you can build AI agents and automations with little or no code. The n8n AI Series at Tertiary Courses Singapore brings all our instructor-led <strong>n8n training</strong> together on one page.</p><p>A popular first project is an <strong>n8n chatbot</strong>. With <strong>RAG</strong> (retrieval-augmented generation), the chatbot looks up your own documents, FAQs and product data before it answers, so replies stay accurate and grounded in your business. Our <strong>n8n RAG chatbot</strong> courses show you step by step how to load documents into a vector store, connect a large language model and publish a working RAG chatbot in n8n.</p><p>Beyond RAG, start with the core skills in Agentic AI Automation with n8n, then automate voice and video AI agents with n8n and apply agentic AI workflows to business processes, email marketing, digital marketing and video creation. Every n8n course is hands-on and ends with working workflows you can reuse at work.</p><p>Funded WSQ and CASL n8n courses are listed first, with up to 70% funding for eligible Singaporeans and PRs and SkillsFuture Credit claimable. Our non-WSQ n8n short courses follow, for learners who want the same practical n8n training in one day.</p>'
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_metadesc, 0, @cat, 'n8n training in Singapore: build an n8n chatbot, an n8n RAG chatbot and AI agent automations. Hands-on WSQ-funded n8n and RAG courses, plus short courses.'
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_metakey, 0, @cat, 'n8n, n8n training, n8n training in Singapore, n8n chatbot, n8n RAG chatbot, RAG course Singapore, WSQ n8n course, n8n AI agents course'
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_active, 0, @cat, 1
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_menu, 0, @cat, 1
FROM dual WHERE @cat IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

-- ---------------------------------------------------------------------------
-- 3) Funded order: n8n-titled WSQ courses first (base + index). Non-WSQ rows
--    are already A-Z after the funded block and are not touched.
-- ---------------------------------------------------------------------------

DROP TEMPORARY TABLE IF EXISTS tmp_n8n_series;
CREATE TEMPORARY TABLE tmp_n8n_series (sku VARCHAR(64) PRIMARY KEY, pos INT);
INSERT INTO tmp_n8n_series VALUES
  ('TGS-2023035977', 1),
  ('TGS-2024042306', 2),
  ('TGS-2024052081', 3),
  ('TGS-2024045801', 4),
  ('TGS-2026064473', 5),
  ('TGS-2023036088', 6),
  ('TGS-2026062147', 7);

UPDATE catalog_category_product cp
JOIN catalog_product_entity p ON p.entity_id = cp.product_id
JOIN tmp_n8n_series t ON t.sku = TRIM(p.sku)
SET cp.position = t.pos
WHERE @cat IS NOT NULL AND cp.category_id = @cat;

UPDATE catalog_category_product_index ci
JOIN catalog_product_entity p ON p.entity_id = ci.product_id
JOIN tmp_n8n_series t ON t.sku = TRIM(p.sku)
SET ci.position = t.pos
WHERE @cat IS NOT NULL AND ci.category_id = @cat;

DROP TEMPORARY TABLE IF EXISTS tmp_n8n_series;

-- A non-funded row still inside the funded block 1..7 drops below it.
UPDATE catalog_category_product cp
JOIN catalog_product_entity p ON p.entity_id = cp.product_id
SET cp.position = cp.position + 7
WHERE @cat IS NOT NULL AND cp.category_id = @cat
  AND p.sku NOT LIKE 'TGS-%' AND cp.position <= 7;

UPDATE catalog_category_product_index ci
JOIN catalog_product_entity p ON p.entity_id = ci.product_id
SET ci.position = ci.position + 7
WHERE @cat IS NOT NULL AND ci.category_id = @cat
  AND p.sku NOT LIKE 'TGS-%' AND ci.position <= 7;

-- ---------------------------------------------------------------------------
-- 4) Guarded flat mirror (store 1) so the menu and page render before the
--    reindex.
-- ---------------------------------------------------------------------------

SET @has_flat := (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'catalog_category_flat_store_1'
);

SET @sql := IF(@has_flat > 0 AND @cat IS NOT NULL,
  'UPDATE catalog_category_flat_store_1 SET position = position + 1 WHERE @needs_move = 1 AND parent_id = @parent AND position >= @newpos AND entity_id <> @cat',
  'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF(@has_flat > 0 AND @cat IS NOT NULL,
  'UPDATE catalog_category_flat_store_1 f JOIN catalog_category_entity e ON e.entity_id = f.entity_id SET f.parent_id = e.parent_id, f.path = e.path, f.level = e.level, f.position = e.position, f.children_count = e.children_count WHERE f.entity_id = @cat OR FIND_IN_SET(f.entity_id, REPLACE(IFNULL(@oldpath, ''''), ''/'', '',''))',
  'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;

SET @sql := IF(@has_flat > 0 AND @cat IS NOT NULL,
  'UPDATE catalog_category_flat_store_1 SET is_active = 1, include_in_menu = 1, name = ''n8n AI Series'' WHERE entity_id = @cat',
  'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
