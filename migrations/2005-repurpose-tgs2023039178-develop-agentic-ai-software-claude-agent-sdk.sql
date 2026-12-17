-- 2005: TGS-2023039178 "WSQ - AI Vibe Coding with C#"
--       -> "WSQ - Develop Agentic AI Software with Claude Agent SDK" (owner request, 17 Dec 2026)
--
-- REPURPOSE in place (entity 1227). SKU unchanged, stays WSQ: funding tags, price, duration, schedule
-- options and the funding / skills-framework / brochure cms_blocks are left alone. TSC unchanged
-- (Software Design ICT-DES-3005-1.1): the supplied LOs are the live LOs with "C#" taken out.
-- Course validity on MySkillsFuture: 20-10-2023 - 19-10-2027. PROBED on SG prod before writing.
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--   * short_description (owner's About), description (5 topics + LSN_DATA marker; the C# sub-topics
--     and quizzes 761-765 leave the lesson, their mmd_lesson_quiz rows are kept)
--   * learning_outcomes cms_block -> the supplied LO1-LO5
--   * prerequisite Software list: .NET SDK -> Python 3; GitHub Copilot -> Claude Developer Platform API key
--   * whoshouldattend -> agentic AI roles; trainerprofile: Dr. Alfred Ang rewritten to the
--     trainer-profile rule; the other three trainers' course paragraphs rewritten, career facts kept
--   * categories (owner: "place under Claude AI Series catalog page"): OUT of 80 C/C++/C#,
--     414 AI Vibe Coding Series, 425 WSQ AI Vibe Coding Courses. IN to 281 Claude AI Series and
--     196 WSQ Agentic AI Courses, placed after the last funded course and above the C- block
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug (same TGS
--     code follows the course), legacy 301s flattened to one hop
--   * search redirects: C# / .NET / ASP.NET terms (incl. those 2004 moved here) -> the C/C++/C#
--     category page (no funded C# or .NET course is left); new-title terms added
--
-- Not touched: up-sells, learner reviews, courseware + brochure links (Drive / PDF).
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023039178' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-ai-vibe-coding-with-c-sharp.html';
SET @new_slug := 'wsq-develop-agentic-ai-software-with-claude-agent-sdk';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Develop Agentic AI Software with Claude Agent SDK';
SET @new_name  := CONCAT('WSQ - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Develop Agentic AI Software with Claude Agent SDK | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build AI agents with Claude Agent SDK: MCP tools, hooks, multi-agent orchestration and testing. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023039178-20261217-050746.png'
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
   SET value = 'Claude Agent SDK course, agentic AI training Singapore, AI agent development course, Model Context Protocol MCP, multi-agent orchestration, human-in-the-loop AI agents, WSQ agentic AI course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong>Develop Agentic AI Software with Claude Agent SDK</strong> is a hands-on course designed to equip learners with the skills to design, develop, test, and deploy intelligent agentic AI applications using the Claude Agent SDK.</p>
<p>Learners will explore AI-assisted software development methodologies and the core components of agentic AI systems, including autonomous agents, tool integration, Model Context Protocol (MCP), memory and context management, and agent orchestration.</p>
<p>Through practical exercises, learners will use the Claude Agent SDK to develop AI agents capable of executing tasks, interacting with external tools and APIs, and automating complex workflows. They will learn to implement essential programming controls, structured outputs, hooks, custom tools, and human-in-the-loop mechanisms to meet functional and software design requirements.</p>
<p>The course also covers the development of multi-agent systems, enabling specialised AI agents to collaborate, delegate tasks, and coordinate workflows. Learners will examine software component interoperability, conduct functional testing, troubleshoot agent execution, and optimise application performance.</p>
<p>By the end of the course, learners will be able to develop functional agentic AI software solutions using the Claude Agent SDK and produce software design documentation aligned with user specifications, including system architecture, agent workflows, component interfaces, and testing requirements.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/claude-ai-series.html">Claude AI courses</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same five topics.
UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1: Agentic AI Software Architecture and Components with Claude Agent SDK","subsecs":[]},{"title":"Topic 2: AI-Assisted Software Development with Claude Agent SDK and MCP Tools","subsecs":[]},{"title":"Topic 3: Implementing Agent Controls, Hooks, Structured Outputs and Human-in-the-Loop Workflows","subsecs":[]},{"title":"Topic 4: Multi-Agent Orchestration, Component Integration, Testing and Debugging","subsecs":[]},{"title":"Topic 5: AI-Assisted Software Design, System Documentation and Deployment","subsecs":[]}] -->
<p><strong>Topic 1: Agentic AI Software Architecture and Components with Claude Agent SDK</strong></p>
<p><strong>Topic 2: AI-Assisted Software Development with Claude Agent SDK and MCP Tools</strong></p>
<p><strong>Topic 3: Implementing Agent Controls, Hooks, Structured Outputs and Human-in-the-Loop Workflows</strong></p>
<p><strong>Topic 4: Multi-Agent Orchestration, Component Integration, Testing and Debugging</strong></p>
<p><strong>Topic 5: AI-Assisted Software Design, System Documentation and Deployment</strong></p>
'
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the Software <li>s; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(value,
       '<li><a href="https://dotnet.microsoft.com/en-us/download" target="_blank">.NET SDK</a>',
       '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a>'),
       '<li>An AI coding assistant with a free tier, e.g. <a href="https://github.com/features/copilot/plans" target="_blank">GitHub Copilot Free</a> in Visual Studio Code</li>',
       '<li>A <a href="https://platform.claude.com/" target="_blank">Claude Developer Platform</a> account with an API key &ndash; pay-as-you-go API credits are required</li>')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok
   AND value NOT LIKE '%platform.claude.com%';

UPDATE catalog_product_entity_text SET value = '<ul><li>Software Developer</li><li>AI Engineer</li><li>Python Developer</li><li>Backend Developer</li><li>Full-Stack Developer</li><li>Machine Learning Engineer</li><li>Integration Developer</li><li>Automation Engineer</li><li>Solution Architect (designing agentic AI systems)</li><li>DevOps Engineer (supporting AI application deployment)</li><li>QA / Test Engineer (testing AI agents)</li><li>Technical Product Manager</li><li>IT Consultant</li><li>Tech Start-up Founder</li></ul>'
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang builds agentic AI software with Claude every day, and several of his public projects use the Claude Agent SDK and the Model Context Protocol (MCP) that this course teaches. Among the more than 300 public repositories on his GitHub, wsq-courseware-generator-claude-streamlit is a courseware generation platform built with the Claude Agent SDK and Streamlit that produces assessment plans, facilitator guides, learner guides, lesson plans, assessments, slides and brochures for Singapore training providers; courseware_claude_agents uses a team of Claude AI agents to turn skills documents into complete courseware packages; notebooklm-mcp bridges Google NotebookLM with Claude over MCP so an agent can create notebooks, manage sources and generate content from plain instructions; and strong-password-generator-mcp is a small MCP server built with FastMCP. Other projects show the same patterns of AI agent development in production: kacificerpr runs purchase approvals with human-in-the-loop steps by email, Asana and Telegram and exposes a REST and MCP API for external agents, and tertiary-wsq-skills packages Claude Code skills that produce courseware in a fixed house style. A full-stack AI developer and Agentic AI solution architect, he is a Claude Certified Architect and a Claude Certified Associate, a Microsoft Certified AI Engineer Associate (AI-102) and an AWS Certified Solutions Architect. He is Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd and founder of Tertiary Courses, and holds a PhD in Electrical Engineering from NUS, an MSc in Electrical and Electronic Engineering from NTU and a B.Sc (Hons) in Physics from NUS.</p>

<p>In this course, Dr. Ang teaches learners to develop agentic AI software with the Claude Agent SDK the way he builds agents in his own projects. Topic 1 covers agentic AI software architecture and the components of an agent built with the Claude Agent SDK: the agent loop, the model, tools, memory and context, and how they map to a functional specification. Topic 2 moves to AI-assisted software development with the Claude Agent SDK and MCP tools, connecting agents to external tools and APIs through the Model Context Protocol and writing custom tools of their own. Topic 3 covers agent controls, hooks, structured outputs and human-in-the-loop workflows that keep agent behaviour reliable and open to review. Topic 4 covers multi-agent orchestration with subagents that collaborate and delegate tasks, component integration, and the testing and debugging of agent runs. Topic 5 covers AI-assisted software design, system documentation and deployment, so learners can write the system architecture, agent workflows, component interfaces and testing requirements for their own solution. Because his own agents generate real courseware and run real approvals, he can show learners where AI agent development goes wrong in practice and how a hook, a permission rule or a human-in-the-loop step fixes it. As an ACTA-certified trainer and DACE-certified curriculum developer, he runs this agentic AI training in Singapore as a progressive hands-on build, and each participant leaves with a working multi-agent application and its design documentation. To see his agent projects, explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>
<p dir="ltr"><strong data-course-bio>Jyoti Chopra:</strong> Jyoti Chopra is a software engineer and IT educator with experience in full-stack development, data analytics and enterprise system design, including large-scale application development projects using C#, Python and SQL. She has led training programmes on programming methodologies, database management and automation, and brings a foundation in both academic and corporate technology environments. Alongside this, she is a design professional who has taught WSQ and professional courses in AutoCAD, graphic design and 3D modelling, with expertise in simulation and 3D visualisation.

In WSQ - Develop Agentic AI Software with Claude Agent SDK, Jyoti applies this full-stack and Python experience to building AI agents. Learners start with the architecture and components of agentic AI software, then develop agents with the Claude Agent SDK and connect them to tools and APIs through the Model Context Protocol (MCP). They implement agent controls, hooks, structured outputs and human-in-the-loop steps, orchestrate multi-agent workflows, test and debug them, and document and deploy the design. Her background in enterprise system design and data-driven solutions helps participants structure agents, tools and data access so the finished application stays maintainable, and they leave able to build, test and document a working agentic AI application.</p>
<p dir="ltr"><strong data-course-bio>Lim Fang Cheng Fritz:</strong> Lim Fang Cheng Fritz is a software developer and computing educator who specialises in C# programming, software engineering and game development. With strong expertise in the Unity and .NET frameworks, he has designed and delivered numerous training programmes that emphasise structured programming, algorithmic problem-solving and clean coding practices. His teaching approach bridges theory with practical application, enabling learners to gain confidence in coding, debugging and system design for both educational and industrial contexts. That grounding in well-structured code gives learners the judgement they need to work productively with AI agents that write and run code for them.

In WSQ - Develop Agentic AI Software with Claude Agent SDK, Fritz brings his focus on structured programming and debugging to agentic AI software. He starts with the components of an agentic AI system so learners understand what they are building, then guides them through developing agents with the Claude Agent SDK and MCP tools, adding controls, hooks, structured outputs and human-in-the-loop steps, and orchestrating several agents that delegate work to each other. Participants test and debug agent runs step by step and document the design, and leave able to read, correct and extend agent code with understanding.</p>
<p dir="ltr"><strong data-course-bio>Matthew Tan:</strong> Matthew Tan is a technology trainer and computer science graduate with deep expertise in C++, C#, ASP.NET and secure systems development. He holds a Bachelor of Computer Science (Digital Systems Security) from the University of Wollongong and has conducted training for Ministry of Education (MOE) schools and private centres across Singapore in coding, design thinking and robotics. His teaching experience spans schools including Chung Cheng High, Anglican High and Singapore Chinese Girls&#x27; School, where his students have achieved national-level awards for research, presentation and robot design, and his teaching emphasises algorithmic problem-solving, debugging and object-oriented design.

In WSQ - Develop Agentic AI Software with Claude Agent SDK, Matthew applies his software engineering and security background to building agentic AI applications. Participants begin with the architecture and components of agentic AI software, then develop agents with the Claude Agent SDK, connect them to tools through MCP, and implement controls, hooks, structured outputs and human-in-the-loop workflows. They go on to orchestrate multiple agents, test and debug the integration, and document and deploy the solution. His security grounding helps learners decide what an agent may and may not do on its own, so they leave able to build agents that are useful and safe to run.</p>'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block SET content = '<p>By the end of the course, learners will be able to:</p><ul><li>LO1: Determine basic software components to meet functional specifications.</li><li>LO2: Apply software methodologies and tools for software creation.</li><li>LO3: Select essential controls and features to meet software design requirements.</li><li>LO4: Examine the interoperability and functionality of software components.</li><li>LO5: Generate design documentation aligned with user specifications.</li></ul>', update_time = NOW()
 WHERE identifier = 'course_TGS-2023039178_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- categories
DROP TEMPORARY TABLE IF EXISTS tmp_1227_old;
CREATE TEMPORARY TABLE tmp_1227_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1227_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id IN (80, 414, 425);
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id IN (80, 414, 425);
DELETE FROM core_url_rewrite WHERE product_id = @e AND is_system = 1 AND @ok AND category_id IN (80, 414, 425);

-- New memberships: slot = after the last TGS- course. Base table and storefront index are numbered
-- differently, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1227_cat;
CREATE TEMPORARY TABLE tmp_1227_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1227_cat (category_id, ukey, pos_b, pos_i)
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

UPDATE catalog_category_product cp JOIN tmp_1227_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1227_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1227_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1227_cat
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
       'TGS-2023039178 repurposed: AI Vibe Coding with C# -> Develop Agentic AI Software with Claude Agent SDK'
  FROM tmp_1227_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1227_old;

-- Product-in-category system rows for the new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1227_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1227_cat;

-- ---------------------------------------------------------------- search redirects
-- C# / .NET / ASP.NET terms -> the C/C++/C# category (SG: funded course or category, never a C- course).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'c-cplusplus-csharp-training.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) <> 'tgs-2023039178';

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Develop Agentic AI Software with Claude Agent SDK' AS q
        UNION ALL SELECT 'WSQ - Develop Agentic AI Software with Claude Agent SDK'
        UNION ALL SELECT 'Claude Agent SDK'
        UNION ALL SELECT 'Claude Agent SDK course') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
