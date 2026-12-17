-- 2008: TGS-2019504591 "WSQ - AI Vibe Coding with Python"
--       -> "WSQ - Advanced Python Coding with AI" (owner request, 17 Dec 2026)
--
-- RETITLE in place (entity 1015 on SG). SKU unchanged, stays WSQ: funding tags, price, duration,
-- schedule options and the funding / skills-framework / brochure / prerequisite cms_blocks are left
-- alone. TSC unchanged (Computational Modelling ICT-DIT-3001-1.1). PROBED on SG prod before writing:
--   * the supplied LO1-LO5 equal the live learning_outcomes block (case only) -> NOT touched;
--   * the supplied Topics 1-5 equal the outline the storefront already renders -> description NOT
--     touched (its LSN_DATA Lesson, 20 labs and quizzes 80-84, stays as the admin Lesson);
--   * validity 01-10-2019 - 30-09-2027 already equals news_from_date / news_to_date -> NOT touched.
-- The non-WSQ twin C138 "AI Vibe Coding with Python" keeps its name and bare slug
-- ai-vibe-coding-with-python; every pattern below is anchored on the 'wsq-' slug so C138 is never hit.
-- What changes:
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--     (rendered with the course's own 8 badges)
--   * short_description (owner's About + the existing AI training links)
--   * trainerprofile: the course name in four bios; Dr. Alfred Ang's paragraph 2 now opens
--     "In this course, Advanced Python Coding with AI" (trainer_bio.py check: OK, 3317 chars)
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy 301s
--     flattened to one hop
--   * search redirects: rows on the old URL -> the new URL, except c0138 -> C138; new-title terms added
--
-- Not touched: categories (still a Python vibe-coding course), whoshouldattend, prerequisite,
-- up-sells, reviews, courseware + brochure PDF.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2019504591' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-ai-vibe-coding-with-python.html';
SET @new_slug := 'wsq-advanced-python-coding-with-ai';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Advanced Python Coding with AI';
SET @new_name  := CONCAT('WSQ - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Advanced Python Coding with AI | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Advanced Python coding with AI: generators, file handling, OOP, databases and exception handling. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2019504591-20261217-053117.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et AND backend_type='text');
SET @a_sd := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_tp := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text SET value = 'Advanced Python course, Python training Singapore, Python coding with AI, AI-assisted Python programming, Python OOP and databases, WSQ Python course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong>Advanced Python Coding with AI</strong> is designed to equip learners with advanced Python programming skills while leveraging Artificial Intelligence (AI) tools to enhance coding efficiency, automate development tasks, and improve code quality.</p>
<p>Learners will explore advanced Python concepts, including comprehensions, generators, file and directory management, Object-Oriented Programming (OOP), database integration, and exception handling. Through hands-on exercises and AI-assisted coding techniques, participants will learn to develop efficient, modular, and maintainable Python applications.</p>
<p>The course also introduces practical applications of generative AI coding assistants to accelerate code generation, debugging, optimisation, and troubleshooting. Learners will gain experience using AI tools to streamline programming workflows and solve real-world coding challenges.</p>
<p>By the end of the course, participants will be able to develop more sophisticated Python applications, manage data and files effectively, integrate databases, and implement robust error-handling mechanisms using AI-assisted development techniques.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/ai-vibe-coding-series.html">AI vibe coding courses</a> and <a href="/python-programming.html">Python courses</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- Course name in the four associate-trainer bios; Dr. Ang's course paragraph opening (trainer-profile rule).
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(value,
         'WSQ - AI Vibe Coding with Python', @new_name),
         'WSQ AI Vibe Coding with Python',   @new_name),
         'This WSQ course is aimed at learners with foundational Python knowledge who want to apply intermediate concepts such as data structures, algorithms and Python libraries in real applications',
         'In this course, Advanced Python Coding with AI, learners with foundational Python knowledge apply comprehensions, generators, file and folder handling, data structures and Python libraries in real applications')
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_1015_old;
CREATE TEMPORARY TABLE tmp_1015_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1015_old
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
       'TGS-2019504591 retitled: AI Vibe Coding with Python -> Advanced Python Coding with AI'
  FROM tmp_1015_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1015_old;

-- ---------------------------------------------------------------- search redirects
-- C138's own course-code search opens C138 (the one allowed C- target on SG).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'ai-vibe-coding-with-python.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('c138', 'c0138');

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Advanced Python Coding with AI' AS q
        UNION ALL SELECT 'WSQ - Advanced Python Coding with AI'
        UNION ALL SELECT 'advanced python course'
        UNION ALL SELECT 'python coding with ai') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
