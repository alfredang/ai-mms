-- 2003: TGS-2026064472 "CASL - AI Vibe Coding for REST API"
--       -> "CASL - Develop Agentic AI Software with OpenAI Agents SDK" (owner request, 17 Dec 2026)
--
-- REPURPOSE in place (entity 1089). SKU unchanged, stays CASL: funding tags, price, duration (16h /
-- 2 sessions), schedule options, the funding / funding-validity (17 Jun 2026 - 16 Jun 2027, already
-- correct) / certification / CASL-skills / skills-framework cms_blocks are left alone. TSC unchanged
-- (Application Development ICT-DIT-3002-1.1): the supplied LOs are the live LOs with "Javascript"
-- generalised. PROBED on SG prod before writing.
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--   * short_description (owner's About), description (6 topics + LSN_DATA marker; the six REST API
--     quizzes 1760-1765 leave the lesson, their mmd_lesson_quiz rows are kept)
--   * learning_outcomes cms_block -> the supplied LO1-LO6 (spelling only corrected)
--   * prerequisite Software list: Python 3, VS Code, OpenAI API account (as sibling TGS-2024042309)
--   * whoshouldattend -> agentic AI roles; trainerprofile: the REST API course sentences only
--   * categories: OUT of 4 Web Development, 96 Javascript, 333 WSQ Web Design. IN to 283 Codex AI
--     Series, 252 AI Courses, 325 WSQ AI Courses (the CASL Codex sibling TGS-2026064535's set),
--     placed after the last funded course and above the C- block
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy
--     301s flattened to one hop
--   * search redirects: JavaScript / web-app terms left over from the course's earlier lives go to the
--     JavaScript / Web Development category pages; new-title terms added
--   * category 301 description names the new title
--   * non-WSQ twin C428 "AI Vibe Coding for REST API": its Funding block linked this course; it now
--     links the funded REST API course TGS-2021010365 "WSQ - Create REST APIs with AI Vibe Coding"
--
-- Not touched: up-sells, learner reviews, courseware + brochure links (Drive / PDF), trainers.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026064472' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'casl-ai-vibe-coding-for-rest-api.html';
SET @new_slug := 'casl-develop-agentic-ai-software-with-openai-agents-sdk';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Develop Agentic AI Software with OpenAI Agents SDK';
SET @new_name  := CONCAT('CASL - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% CASL Develop Agentic AI Software with OpenAI Agents SDK | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build agentic AI apps with the OpenAI Agents SDK: tools, handoffs, guardrails, MCP and tracing. Up to 70% CASL funding; SkillsFuture Credit claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2026064472-20261217-045618.png'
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
   SET value = 'OpenAI Agents SDK course, agentic AI training Singapore, AI agent development course, multi-agent workflows, MCP integration, agent guardrails and tracing, CASL agentic AI course, SkillsFuture Credit course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<p><strong>Develop Agentic AI Software with OpenAI Agents SDK</strong> is a hands-on course designed to equip learners with the knowledge and practical skills to design, develop, test, and document intelligent agentic AI applications using the OpenAI Agents SDK.</p>',
     '<p>Learners will explore the fundamental components of agentic AI software, including AI agents, tools, instructions, memory, context management, and agent orchestration. Through practical exercises, learners will apply AI-assisted programming methodologies to develop autonomous AI agents capable of reasoning, executing tasks, interacting with external systems, and collaborating within multi-agent workflows.</p>',
     '<p>The course covers the implementation of function calling, agent handoffs, structured outputs, guardrails, and Model Context Protocol (MCP) integration to build reliable and interoperable AI applications. Learners will also explore agent tracing, debugging, testing, and performance evaluation to improve software functionality, reliability, and security.</p>',
     '<p>By the end of the course, learners will be able to develop functional agentic AI software solutions using the OpenAI Agents SDK, integrate multiple agents and external tools, evaluate software components, and produce technical design documentation aligned with user specifications and business requirements.</p>')
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same six topics.
UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<!-- LSN_DATA: [',
       '{"title":"Topic 1: Fundamentals of Agentic AI Application Development with OpenAI Agents SDK","subsecs":[]},',
       '{"title":"Topic 2: Developing Reusable Agent Functions, Tools and Security Controls","subsecs":[]},',
       '{"title":"Topic 3: Integrating and Customising AI Agents, Tools and Multi-Agent Workflows","subsecs":[]},',
       '{"title":"Topic 4: Error Handling, Testing, Tracing and Debugging Agentic AI Applications","subsecs":[]},',
       '{"title":"Topic 5: Object-Oriented Programming for AI Agents, Classes and Software Components","subsecs":[]},',
       '{"title":"Topic 6: Developing and Integrating APIs for Agentic AI Applications","subsecs":[]}] -->\n',
     '<p><strong>Topic 1: Fundamentals of Agentic AI Application Development with OpenAI Agents SDK</strong></p>\n',
     '<p><strong>Topic 2: Developing Reusable Agent Functions, Tools and Security Controls</strong></p>\n',
     '<p><strong>Topic 3: Integrating and Customising AI Agents, Tools and Multi-Agent Workflows</strong></p>\n',
     '<p><strong>Topic 4: Error Handling, Testing, Tracing and Debugging Agentic AI Applications</strong></p>\n',
     '<p><strong>Topic 5: Object-Oriented Programming for AI Agents, Classes and Software Components</strong></p>\n',
     '<p><strong>Topic 6: Developing and Integrating APIs for Agentic AI Applications</strong></p>\n')
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the Software <li>s; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(value,
       '<li><a href="https://nodejs.org/en/download" target="_blank">Node.js (LTS)</a> &ndash; free</li>',
       '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a> &ndash; free</li>'),
       '<li><a href="https://code.visualstudio.com/download" target="_blank">Visual Studio Code</a> &ndash; free</li>',
       CONCAT('<li><a href="https://code.visualstudio.com/download" target="_blank">Visual Studio Code</a> &ndash; free</li>\n',
              '<li><a href="https://platform.openai.com/" target="_blank">An OpenAI API account</a> &ndash; pay-as-you-go API credits are required</li>'))
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok
   AND value NOT LIKE '%platform.openai.com%';

UPDATE catalog_product_entity_text
   SET value = CONCAT('<ul>',
     '<li>Software Developer</li><li>AI Engineer</li><li>Python Developer</li><li>Backend Developer</li>',
     '<li>Full-Stack Developer</li><li>Machine Learning Engineer</li><li>Integration Developer</li>',
     '<li>Automation Engineer</li><li>Solution Architect (designing agentic AI systems)</li>',
     '<li>DevOps Engineer (supporting AI application deployment)</li><li>Data Engineer</li>',
     '<li>QA / Test Engineer (testing AI agents)</li><li>Technical Product Manager</li>',
     '<li>IT Specialist (wanting to build AI agents)</li><li>Tech Start-up Founder</li></ul>')
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

-- Course sentences only; career-history facts stay.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(value,
       'In his REST API training, Shahul emphasizes project-based learning, guiding participants in designing and building functional API services with AI coding assistants. His sessions cover endpoint design, request handling, data validation, authentication, and integration with client applications.',
       'In his agentic AI training, Shahul emphasizes project-based learning, guiding participants in designing and building functional AI agents with the OpenAI Agents SDK. His sessions cover agent tools, function calling, handoffs, guardrails, and integration with external systems and APIs.'),
       'acquire the confidence to develop APIs that meet professional standards',
       'acquire the confidence to develop AI agents that meet professional standards'),
       'In his REST API courses, Fritz emphasizes technical mastery in API fundamentals and AI-assisted development workflows. He guides learners in building end-to-end services, from structuring routes and handling requests to deploying APIs on cloud platforms.',
       'In his agentic AI courses, Fritz emphasizes technical mastery in agent fundamentals and AI-assisted development workflows. He guides learners in building end-to-end agentic applications, from defining agents and tools to testing, tracing and deploying them.'),
       'problem-solving mindset to succeed in backend development.',
       'problem-solving mindset to succeed in agentic AI software development.'),
       'His training covers REST API fundamentals, asynchronous programming, authentication, and deployment workflows, preparing participants to design and implement modern API services effectively.',
       'His training covers AI agent fundamentals, asynchronous programming, API integration, and deployment workflows, preparing participants to design and implement modern agentic AI applications effectively.')
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block
   SET content = CONCAT(
     '<p>By end of the course, learners should be able to</p>\n<ul>\n',
     '<li>LO1: Code for simple application development.</li>\n',
     '<li>LO2: Code and reuse functions, and identify potential Javascript security risks.</li>\n',
     '<li>LO3: Embed and modify software elements.</li>\n',
     '<li>LO4: Handle software errors and debugging.</li>\n',
     '<li>LO5: Code software classes and objects.</li>\n',
     '<li>LO6: Code software API.</li>\n</ul>'),
       update_time = NOW()
 WHERE identifier = 'course_TGS-2026064472_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- categories
DROP TEMPORARY TABLE IF EXISTS tmp_1089_old;
CREATE TEMPORARY TABLE tmp_1089_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1089_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id IN (4, 96, 333);
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id IN (4, 96, 333);
DELETE FROM core_url_rewrite WHERE product_id = @e AND is_system = 1 AND @ok AND category_id IN (4, 96, 333);

-- New memberships: slot = after the last TGS- course. Base table and storefront index are numbered
-- differently, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1089_cat;
CREATE TEMPORARY TABLE tmp_1089_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1089_cat (category_id, ukey, pos_b, pos_i)
SELECT c.id, c.ukey,
       (SELECT IFNULL(MAX(cp.position), 0) + 1 FROM catalog_category_product cp
          JOIN catalog_product_entity p ON p.entity_id = cp.product_id
         WHERE cp.category_id = c.id AND p.sku LIKE 'TGS-%'),
       (SELECT IFNULL(MAX(ci.position), 0) + 1 FROM catalog_category_product_index ci
          JOIN catalog_product_entity p ON p.entity_id = ci.product_id
         WHERE ci.category_id = c.id AND ci.store_id = @sid AND p.sku LIKE 'TGS-%')
  FROM (SELECT 252 AS id, 'artificial-intelligence-courses' AS ukey
        UNION ALL SELECT 283, 'codex-ai-series'
        UNION ALL SELECT 325, 'wsq-ai-courses') c
  JOIN catalog_category_entity ce ON ce.entity_id = c.id
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM catalog_category_product x WHERE x.category_id = c.id AND x.product_id = @e);

UPDATE catalog_category_product cp JOIN tmp_1089_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1089_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1089_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1089_cat
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;

-- ---------------------------------------------------------------- URL rewrites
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

-- Every old system path (dropped categories included) 301s to the new bare slug.
INSERT IGNORE INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options, description)
SELECT o.store_id, CONCAT('manual-301-', MD5(o.request_path), '-', o.store_id), o.request_path, @new, 0, 'RP',
       'TGS-2026064472 repurposed: AI Vibe Coding for REST API -> Develop Agentic AI Software with OpenAI Agents SDK'
  FROM tmp_1089_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1089_old;

-- Product-in-category system rows for the new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1089_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1089_cat;

-- ---------------------------------------------------------------- search redirects
-- Terms from the course's JavaScript / web-app lives go to those category pages, not the new course.
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'javascript-training-courses.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('wsq javascript', 'nicf - javascript programming for beginners',
       'javascript for beginners', 'wsq - javascript programming for beginners',
       'javascript programming for beginners', 'javascript fundamental', '.js', 'tgs-2020504192',
       'wsq - hands-on web app development with javascript');

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'web-design-courses.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('progressive web app', 'web app development',
       'prototyping and ui design for web app development');

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Develop Agentic AI Software with OpenAI Agents SDK' AS q
        UNION ALL SELECT 'CASL - Develop Agentic AI Software with OpenAI Agents SDK'
        UNION ALL SELECT 'OpenAI Agents SDK'
        UNION ALL SELECT 'OpenAI Agents SDK course') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));

-- ---------------------------------------------------------------- category 301 names the course
UPDATE catalog_category_entity_text v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.attribute_code = 'description'
   SET v.value = REPLACE(v.value,
       'Agentic AI Solutions with ChatGPT Work and Codex and AI Vibe Coding for REST API.',
       'Agentic AI Solutions with ChatGPT Work and Codex and Develop Agentic AI Software with OpenAI Agents SDK.')
 WHERE @ok AND v.entity_id = 301;

-- ---------------------------------------------------------------- non-WSQ twin C428's funding link
UPDATE cms_block
   SET content = REPLACE(content,
       '<a href="https://www.tertiarycourses.com.sg/casl-ai-vibe-coding-for-rest-api.html" title="CASL - AI Vibe Coding for REST API">CASL - AI Vibe Coding for REST API</a>',
       '<a href="https://www.tertiarycourses.com.sg/wsq-create-rest-apis-with-ai-vibe-coding.html" title="WSQ - Create REST APIs with AI Vibe Coding">WSQ - Create REST APIs with AI Vibe Coding</a>'),
       update_time = NOW()
 WHERE identifier = 'course_C428_funding_and_grant' AND @ok
   AND content LIKE '%casl-ai-vibe-coding-for-rest-api.html%';
UPDATE cms_block
   SET content = REPLACE(content, 'For CASL funding, please checkout', 'For WSQ funding, please checkout'),
       update_time = NOW()
 WHERE identifier = 'course_C428_funding_and_grant' AND @ok
   AND content LIKE '%wsq-create-rest-apis-with-ai-vibe-coding.html%';
