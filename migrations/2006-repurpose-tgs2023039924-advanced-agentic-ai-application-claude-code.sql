-- 2006: TGS-2023039924 "WSQ - AI Vibe Coding with Rust"
--       -> "WSQ - Advanced Agentic AI Application with Claude Code" (owner request, 17 Dec 2026)
--
-- REPURPOSE in place (entity 1308). SKU unchanged, stays WSQ: funding tags, price, duration, schedule
-- options and the funding / certification / skills-framework / brochure cms_blocks are left alone.
-- TSC unchanged (Software Design ICT-DES-3005-1.1). The supplied LO1-LO5 already match the live
-- learning_outcomes block word for word, so that block is not touched.
-- Course validity on MySkillsFuture: 15-11-2023 - 14-11-2027 (already in migration 876). PROBED on SG prod.
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--   * short_description (owner's About), description (5 topics + LSN_DATA marker; the Rust sub-topics
--     and quizzes 858-862 leave the lesson, their mmd_lesson_quiz rows are kept)
--   * prerequisite Software list: Rust toolchain -> Claude Pro + Claude Code; GitHub Copilot -> Python 3
--   * whoshouldattend -> agentic AI roles; trainerprofile (Dr. Alfred Ang only) rewritten to the
--     trainer-profile rule
--   * categories (owner: "place under Claude AI Series catalog page"): OUT of 75 Rust,
--     414 AI Vibe Coding Series, 425 WSQ AI Vibe Coding Courses. IN to 281 Claude AI Series and
--     196 WSQ Agentic AI Courses, placed after the last funded course and above the C- block
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug (same TGS
--     code follows the course), legacy 301s flattened to one hop
--   * search redirects: Rust terms -> Programming category (no Rust course is left); the old title ->
--     AI Vibe Coding Series; "advanced Agentic AI Applications with Claude Code" -> this course;
--     everything else that pointed at the old slug follows the course; new-title terms added
--   * also: TGS-2023039178 (migration 2005) stored the trainer checker's report lines in front of its
--     trainerprofile blob; they are stripped here (2005 itself is corrected for fresh databases)
--
-- Not touched: up-sells / related products, learner reviews, courseware + brochure links (Drive / PDF).
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023039924' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-ai-vibe-coding-with-rust.html';
SET @new_slug := 'wsq-advanced-agentic-ai-application-with-claude-code';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Advanced Agentic AI Application with Claude Code';
SET @new_name  := CONCAT('WSQ - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Advanced Agentic AI Application with Claude Code | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build agentic AI apps with Claude Code: MCP servers, hooks, multi-agent teams and agent testing. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023039924-20261217-051706.png'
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
   SET value = 'advanced Claude Code course, Claude Code training Singapore, agentic AI application development, MCP server development, Claude Code hooks, multi-agent AI systems, WSQ Claude Code course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p>This advanced hands-on <strong>Advanced Agentic AI Application with Claude Code</strong> course equips learners with the practical skills to design, develop, and deploy sophisticated Agentic AI applications using Claude Code. Participants will explore AI-assisted programming methodologies, leveraging Claude Code Tools, Skills, Hooks, and the Model Context Protocol (MCP) to build intelligent and autonomous AI agents.</p>
<p>Learners will develop MCP clients and servers to connect AI agents with external tools, APIs, and data sources. They will also learn to create custom Claude Code Hooks to automate development workflows, enforce execution controls, and improve agent reliability. Through practical projects, participants will build an end-to-end customer support resolution agent capable of handling enquiries, executing tasks, and automating issue resolution.</p>
<p>Participants will also design multi-agent research teams that coordinate specialised AI agents to perform complex research, analyse information, and generate structured outputs. The course emphasises agent orchestration, programming controls, system interoperability, testing, and technical documentation.</p>
<p>By the end of the course, learners will be able to develop, integrate, test, and document advanced Agentic AI applications aligned with functional specifications and business requirements.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/claude-ai-series.html">Claude AI courses</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same five topics.
UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1: Claude Code Tools, Skills and Agentic AI Application Architecture","subsecs":[]},{"title":"Topic 2: Building MCP Clients and Servers with Claude Code","subsecs":[]},{"title":"Topic 3: Developing End-to-End Customer Support Resolution Agents with Claude Code Hooks","subsecs":[]},{"title":"Topic 4: Building Multi-Agent Research Teams and Integrating AI Agent Components","subsecs":[]},{"title":"Topic 5: Structured Output, Agent Testing and AI-Assisted Software Design Documentation","subsecs":[]}] -->
<p><strong>Topic 1: Claude Code Tools, Skills and Agentic AI Application Architecture</strong></p>
<p><strong>Topic 2: Building MCP Clients and Servers with Claude Code</strong></p>
<p><strong>Topic 3: Developing End-to-End Customer Support Resolution Agents with Claude Code Hooks</strong></p>
<p><strong>Topic 4: Building Multi-Agent Research Teams and Integrating AI Agent Components</strong></p>
<p><strong>Topic 5: Structured Output, Agent Testing and AI-Assisted Software Design Documentation</strong></p>
'
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the Software <li>s; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(value,
       '<li><a href="https://rustup.rs/" target="_blank">Rust toolchain (rustup)</a> &ndash; free</li>',
       '<li><a href="https://claude.ai/" target="_blank">A Claude Pro (or higher) subscription</a> &ndash; required</li>
<li><a href="https://code.claude.com/docs/en/setup" target="_blank">Claude Code</a> &ndash; included with the Claude Pro subscription</li>'),
       '<li>An AI coding assistant with a free tier, e.g. <a href="https://github.com/features/copilot/plans" target="_blank">GitHub Copilot Free</a> in Visual Studio Code</li>',
       '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a> &ndash; free</li>')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok
   AND value NOT LIKE '%code.claude.com%';

UPDATE catalog_product_entity_text SET value = '<ul><li>Software Developer</li><li>AI Engineer</li><li>AI Developer</li><li>Python Developer</li><li>Backend Developer</li><li>Full-Stack Developer</li><li>Integration Developer</li><li>Automation Engineer</li><li>AI Solution Architect</li><li>Customer Support Systems Developer</li><li>QA / Test Engineer (testing AI agents)</li><li>DevOps Engineer (supporting AI application deployment)</li><li>Technical Product Manager</li><li>IT Consultant</li><li>Existing Claude Code users moving from coding assistance to building agentic AI applications</li></ul>'
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang builds agentic AI applications with Claude Code every day, and his public projects show the Claude Code tools, skills, hooks and Model Context Protocol (MCP) integrations that this advanced course teaches. Among the more than 300 public repositories on his GitHub, skills is a collection of Claude Code skills that auto-detect and start any app, generate READMEs, push to Docker Hub and scan for secrets, and tertiary-wsq-skills packages Claude Code skills that produce courseware in a fixed house style. notebooklm-mcp bridges Google NotebookLM with Claude over MCP so an agent can create notebooks, manage sources and generate content from plain instructions, and strong-password-generator-mcp is a small MCP server built with FastMCP. courseware_claude_agents uses a team of Claude AI agents to turn skills documents into complete courseware packages, and kacificerpr runs purchase approvals with human-in-the-loop steps by email, Asana and Telegram and exposes a REST and MCP API for external agents. A full-stack AI developer and Agentic AI solution architect, he is a Claude Certified Architect and a Claude Certified Associate, a Microsoft Certified AI Engineer Associate (AI-102) and an AWS Certified Solutions Architect. He is Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd and founder of Tertiary Courses, and holds a PhD in Electrical Engineering from NUS, an MSc in Electrical and Electronic Engineering from NTU and a B.Sc (Hons) in Physics from NUS.</p>

<p>In this course, Dr. Ang teaches advanced agentic AI application development with Claude Code the way he builds agents in his own projects. Topic 1 covers Claude Code tools, skills and agentic AI application architecture, mapping the components of an agent to a functional specification. Topic 2 moves to building MCP clients and servers with Claude Code, so agents can reach external tools, APIs and data sources. Topic 3 develops an end-to-end customer support resolution agent and uses Claude Code hooks to automate workflows, enforce execution controls and make the agent more reliable. Topic 4 builds multi-agent research teams in which specialised agents share out research, analysis and reporting, and integrates the agent components into one application. Topic 5 covers structured output, agent testing and AI-assisted software design documentation, so learners can test their agents and document the architecture, interfaces and test cases. Because his own MCP servers, skills and multi-agent tools run real courseware and approval work, he can show learners where agentic AI applications go wrong in practice and how a hook, a permission rule or a human-in-the-loop step fixes it. As an ACTA-certified trainer and DACE-certified curriculum developer, he runs this Claude Code training in Singapore as a progressive hands-on build, and each participant leaves with a working multi-agent application and its design documentation. To see his agent projects, explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- TGS-2023039178 (2005): drop the "paragraph 1: ... OK" checker lines stored ahead of the first trainer.
SET @e178 := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023039178' LIMIT 1);
UPDATE catalog_product_entity_text
   SET value = SUBSTRING(value, LOCATE('<p><strong data-course-bio>', value))
 WHERE attribute_id = @a_tp AND entity_id = @e178 AND @e178 IS NOT NULL
   AND IFNULL(@mms_instance, 'SG') = 'SG'
   AND value LIKE 'paragraph 1:%' AND LOCATE('<p><strong data-course-bio>', value) > 1;

-- ---------------------------------------------------------------- categories
DROP TEMPORARY TABLE IF EXISTS tmp_1308_old;
CREATE TEMPORARY TABLE tmp_1308_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1308_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id IN (75, 414, 425);
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id IN (75, 414, 425);
DELETE FROM core_url_rewrite WHERE product_id = @e AND is_system = 1 AND @ok AND category_id IN (75, 414, 425);

-- New memberships: slot = after the last TGS- course. Base table and storefront index are numbered
-- differently, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1308_cat;
CREATE TEMPORARY TABLE tmp_1308_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1308_cat (category_id, ukey, pos_b, pos_i)
SELECT c.id, c.ukey,
       (SELECT IFNULL(MAX(cp.position), 0) + 1 FROM catalog_category_product cp
          JOIN catalog_product_entity p ON p.entity_id = cp.product_id
         WHERE cp.category_id = c.id AND p.sku LIKE 'TGS-%'),
       (SELECT IFNULL(MAX(ci.position), 0) + 1 FROM catalog_category_product_index ci
          JOIN catalog_product_entity p ON p.entity_id = ci.product_id
         WHERE ci.category_id = c.id AND ci.store_id = @sid AND p.sku LIKE 'TGS-%')
  FROM (SELECT 281 AS id, 'claude-ai-series' AS ukey
        UNION ALL SELECT 196, 'wsq-agentic-ai-courses') c
  JOIN catalog_category_entity ce ON ce.entity_id = c.id
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM catalog_category_product x WHERE x.category_id = c.id AND x.product_id = @e);

UPDATE catalog_category_product cp JOIN tmp_1308_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1308_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1308_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1308_cat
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
       'TGS-2023039924 repurposed: AI Vibe Coding with Rust -> Advanced Agentic AI Application with Claude Code'
  FROM tmp_1308_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1308_old;

-- Product-in-category system rows for the new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1308_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1308_cat;

-- ---------------------------------------------------------------- search redirects
-- SG: a funded course or a category, never a C- course.
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'ai-vibe-coding-series.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('ai vibe coding with rust', 'wsq - ai vibe coding with rust');

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'programming-courses.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(query_text) LIKE '%rust%';

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE @ok AND store_id = @sid
   AND LOWER(TRIM(query_text)) = 'advanced agentic ai applications with claude code';

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Advanced Agentic AI Application with Claude Code' AS q
        UNION ALL SELECT 'WSQ - Advanced Agentic AI Application with Claude Code'
        UNION ALL SELECT 'Advanced Claude Code'
        UNION ALL SELECT 'Claude Code advanced course') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
