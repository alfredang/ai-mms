-- 1995: TGS-2023018262 "WSQ - Build Your Online Presence and Website with Wix for Beginners"
--       -> "WSQ - Harness AI To Build Next-Level Websites" (owner request, 11 Dec 2026)
--
-- Follows 1994-retitle-tgs2023018262-* (title, slug, cover and 301s, applied the same evening from a
-- parallel request). This file carries the owner's full new content and is complete on its own: the
-- name / slug / rewrite steps below are no-ops after 1994.
--
-- REPURPOSE in place (entity 1093). SKU unchanged, stays WSQ: funding tags, price, duration (16h /
-- 2 sessions), schedule options and the funding / skills-framework / certification cms_blocks are left
-- alone. The TSC is unchanged (Content Management ICT-SNM-3026-1.1): the supplied LOs are the live LOs
-- with "with Wix editor" removed. PROBED on SG prod before writing.
--   * name (keeps the "WSQ - " prefix), url_key / url_path, meta_title (full rendered shape,
--     seo-meta.md), meta_description, meta_keyword, cover alt labels + media-gallery label
--   * course_image_url -> new R2 cover, same 7 badges (HTTP 200 checked)
--   * short_description (About), description (3 topics + LSN_DATA marker). The three Wix quizzes
--     (414-416, no attempts) leave the lesson; their mmd_lesson_quiz rows are kept.
--   * learning_outcomes cms_block -> the supplied LO1-LO3
--   * prerequisite Software list: Node.js, VS Code, AI coding assistant (the list the sibling AI vibe
--     coding web courses carry) instead of a Wix account; whoshouldattend + trainerprofile: "Wix" out
--   * categories: OUT of 138 "Wix" (inactive). IN to 252 AI Courses, 325 WSQ AI Courses, 414 AI Vibe
--     Coding Series, 425 WSQ AI Vibe Coding Courses, 301 + 333 (WSQ IT / Web Design & Full Stack),
--     placed after the last funded course and above the C- block (category-ordering rule)
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy
--     301s flattened to one hop
--   * search redirects still pointing at the old page (the course code + generic website terms) -> new
--     page; new-title terms added. Wix terms already go to the Content Management category.
--   * meta description / keywords of categories 4, 17, 21, 323: the Wix mention goes (no live course
--     teaches Wix now; C858 is disabled)
--
-- Not touched: learner reviews, up-sells, courseware + brochure links (Drive), pending blog draft 242.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023018262' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-build-your-online-presence-and-website-with-wix-for-beginners.html';
SET @new_slug := 'wsq-harness-ai-to-build-next-level-websites';
SET @new := CONCAT(@new_slug, '.html');
SET @new_name := 'WSQ - Harness AI To Build Next-Level Websites';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Harness AI To Build Next-Level Websites | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build next-level websites with AI vibe coding: HTML, CSS, JavaScript, testing and deployment. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
         ELSE @new_name END
 WHERE v.entity_id = @e AND @ok
   AND a.attribute_code IN ('name','url_key','url_path','meta_title','meta_description',
                            'image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_name
 WHERE m.entity_id = @e AND @ok;

SET @a_ciu := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='course_image_url' AND entity_type_id=@et);
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023018262-20261211-140341.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et AND backend_type='text');
SET @a_sd   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_desc := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='description'       AND entity_type_id=@et);
SET @a_pre  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='prerequisite'      AND entity_type_id=@et);
SET @a_who  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='whoshouldattend'   AND entity_type_id=@et);
SET @a_tp   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text
   SET value = 'AI website building course, AI web design training Singapore, AI vibe coding websites, generative AI for web development, HTML CSS JavaScript with AI, WSQ AI website course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<p>This <strong>Harness AI to Build Next-Level Websites</strong> course equips learners with practical skills to use Generative AI and AI-assisted development tools to design, build, enhance, and deploy modern websites. The course introduces <strong>AI Vibe Coding</strong>, enabling learners to translate natural-language ideas and business requirements into functional web pages and applications without having to manually develop every component from scratch.</p>\n',
     '<p>Learners will use AI to generate and refine HTML, CSS, JavaScript, layouts, navigation, forms, and interactive website features. They will explore how Generative AI can support website planning, content creation, responsive design, user interface (UI) development, user experience (UX), accessibility, and search engine optimisation.</p>\n',
     '<p>The course also covers using AI to analyse requirements, troubleshoot code, identify errors, recommend improvements, and rapidly prototype new website functionality. Learners will apply AI-assisted workflows to integrate forms, APIs, databases, multimedia, and other web technologies while testing websites across different devices and browsers.</p>\n',
     '<p>Through hands-on website projects, participants will use AI Vibe Coding to move from initial concept and prompt creation through development, testing, optimisation, and deployment. Emphasis is placed on validating AI-generated code, website security, performance, responsible AI usage, and maintaining human oversight to create reliable, engaging, and business-ready websites.</p>')
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same three topics.
UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<!-- LSN_DATA: [',
       '{"title":"Topic 1: AI-Powered Website Content Management and Web Policies","subsecs":[]},',
       '{"title":"Topic 2: AI-Assisted Web Asset Management and Market Analysis","subsecs":[]},',
       '{"title":"Topic 3: AI-Driven Website Performance, Plugins and Customer Experience Optimisation","subsecs":[]}] -->\n',
     '<p><strong>Topic 1: AI-Powered Website Content Management and Web Policies</strong></p>\n',
     '<p><strong>Topic 2: AI-Assisted Web Asset Management and Market Analysis</strong></p>\n',
     '<p><strong>Topic 3: AI-Driven Website Performance, Plugins and Customer Experience Optimisation</strong></p>\n')
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the Software <li>; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<li><a href="https://www.wix.com/" target="_blank">A free Wix account</a></li>',
       CONCAT('<li><a href="https://nodejs.org/en/download" target="_blank">Node.js (LTS)</a> &ndash; free</li>\n',
              '<li><a href="https://code.visualstudio.com/download" target="_blank">Visual Studio Code</a> &ndash; free</li>\n',
              '<li>An AI coding assistant with a free tier, e.g. <a href="https://github.com/features/copilot/plans" target="_blank">GitHub Copilot Free</a> in Visual Studio Code</li>'))
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(REPLACE(value,
       '<li>Wix Web Developer</li>', '<li>Web Developer</li>'),
       'E-commerce Manager (using Wix platform)', 'E-commerce Manager'),
       'SEO Specialist (specific to Wix optimization)', 'SEO Specialist'),
       'Event Coordinator (for event-specific sites on Wix)', 'Event Coordinator (for event-specific sites)')
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

-- Course sentences only; career-history facts stay.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(REPLACE(value,
       'design, customize, and launch their own Wix websites effectively', 'design, build, and launch their own websites effectively with the help of AI'),
       'creating impactful Wix websites', 'creating impactful websites'),
       'building and customizing Wix websites', 'building and customizing websites'),
       'integrate Wix websites into', 'integrate their websites into')
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block
   SET content = CONCAT(
     '<p>By the end of the course, learners will be able to:</p>\n<ul>\n',
     '<li>LO1: Implement policies, post and update content.</li>\n',
     '<li>LO2: Maintain web assets and awareness of market offerings.</li>\n',
     '<li>LO3: Measure performance, recommend appropriate plugins and generate ideas to improve customer experience.</li>\n</ul>'),
       update_time = NOW()
 WHERE identifier = 'course_TGS-2023018262_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- categories
DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id = 138;
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id = 138;

-- New memberships: slot = after the last TGS- course. Base table and storefront index are numbered
-- differently, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1093_cat;
CREATE TEMPORARY TABLE tmp_1093_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1093_cat (category_id, ukey, pos_b, pos_i)
SELECT c.id, c.ukey,
       (SELECT IFNULL(MAX(cp.position), 0) + 1 FROM catalog_category_product cp
          JOIN catalog_product_entity p ON p.entity_id = cp.product_id
         WHERE cp.category_id = c.id AND p.sku LIKE 'TGS-%'),
       (SELECT IFNULL(MAX(ci.position), 0) + 1 FROM catalog_category_product_index ci
          JOIN catalog_product_entity p ON p.entity_id = ci.product_id
         WHERE ci.category_id = c.id AND ci.store_id = @sid AND p.sku LIKE 'TGS-%')
  FROM (SELECT 252 AS id, 'artificial-intelligence-courses' AS ukey
        UNION ALL SELECT 301, 'wsq-it-security-courses'
        UNION ALL SELECT 325, 'wsq-ai-courses'
        UNION ALL SELECT 333, 'wsq-web-design-cms-courses'
        UNION ALL SELECT 414, 'ai-vibe-coding-series'
        UNION ALL SELECT 425, 'wsq-ai-vibe-coding-courses') c
  JOIN catalog_category_entity ce ON ce.entity_id = c.id
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM catalog_category_product x WHERE x.category_id = c.id AND x.product_id = @e);

UPDATE catalog_category_product cp JOIN tmp_1093_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1093_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1093_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1093_cat
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_1093_old;
CREATE TEMPORARY TABLE tmp_1093_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1093_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- Dropped category: its system row goes. Its old path still 301s below, to the bare slug.
DELETE FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok AND category_id = 138;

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
       'TGS-2023018262 repurposed: Wix for Beginners -> Harness AI To Build Next-Level Websites'
  FROM tmp_1093_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1093_old;

-- Product-in-category system rows for the new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1093_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1093_cat;

-- ---------------------------------------------------------------- search redirects
UPDATE catalogsearch_query
   SET redirect = CONCAT('https://www.tertiarycourses.com.sg/', @new)
 WHERE redirect = CONCAT('https://www.tertiarycourses.com.sg/', @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT('https://www.tertiarycourses.com.sg/', @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Harness AI To Build Next-Level Websites' AS q
        UNION ALL SELECT 'WSQ - Harness AI To Build Next-Level Websites') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));

-- ---------------------------------------------------------------- category meta that promised Wix
UPDATE catalog_category_entity_text v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   SET v.value = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(v.value,
         'or start with Wix and ASP.NET', 'or start with ASP.NET'),
         'with WordPress, Wix and AI for eCommerce', 'with WordPress and AI for eCommerce'),
         'with Shopify, WordPress and Wix, use AI', 'with Shopify and WordPress, use AI'),
         'build a website with Wix and', 'build a website with AI and'),
         'Wix website course', 'AI website course'),
         'wix website course', 'ai website course')
 WHERE @ok AND v.entity_id IN (4, 17, 21, 323)
   AND a.attribute_code IN ('meta_description', 'meta_keywords');
