-- 2004: TGS-2023040477 "WSQ - Build ASP.NET Web Apps with Vibe Coding"
--       -> "WSQ - Develop Agentic AI Software with Microsoft Agent Framework" (owner request, 17 Dec 2026)
--
-- REPURPOSE in place (entity 1460). SKU unchanged, stays WSQ: funding tags, price, duration, schedule
-- options and the funding / certification / skills-framework / brochure cms_blocks are left alone.
-- TSC unchanged (Software Design ICT-DES-3005-1.1): the supplied LOs are the live LOs with ASP.NET
-- swapped for Microsoft Agent framework. Course validity on MySkillsFuture: 04-12-2023 - 03-12-2027.
-- PROBED on SG prod before writing.
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--   * short_description (owner's About), description (5 topics + LSN_DATA marker; the old ASP.NET
--     sub-topics leave the lesson)
--   * learning_outcomes cms_block -> the supplied LO1-LO5 ("Micrrosoft" corrected)
--   * prerequisite Software list: .NET SDK -> Python 3; GitHub Copilot -> Azure AI Foundry / OpenAI API
--   * whoshouldattend -> agentic AI roles; trainerprofile: Dr. Alfred Ang rewritten to the
--     trainer-profile rule; the other four trainers' course paragraphs rewritten, career facts kept
--   * categories (owner: "place it under Microsoft Copilot Series"): OUT of 4 Web Development,
--     352 Web Framework (retired), 414 AI Vibe Coding Series, 425 WSQ AI Vibe Coding Courses.
--     IN to 357 Microsoft Copilot Series, 11 Microsoft, 196 WSQ Agentic AI Courses, placed after the
--     last funded course and above the C- block
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug (same TGS
--     code follows the course), legacy 301s flattened to one hop
--   * search redirects: ASP.NET / .NET terms -> the funded .NET course TGS-2023039178 "WSQ - AI Vibe
--     Coding with C#"; "web app" -> Web Development category; new-title terms added
--
-- Not touched: up-sells, learner reviews, courseware + brochure links (Drive / PDF).
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023040477' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-build-asp-net-web-apps-with-vibe-coding.html';
SET @new_slug := 'wsq-develop-agentic-ai-software-with-microsoft-agent-framework';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Develop Agentic AI Software with Microsoft Agent Framework';
SET @new_name  := CONCAT('WSQ - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Develop Agentic AI Software with Microsoft Agent Framework | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Develop AI agents with Microsoft Agent Framework: tools, memory, workflows and testing. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2023040477-20261217-050149.png'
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
   SET value = 'Microsoft Agent Framework course, agentic AI training Singapore, AI agent development course, multi-agent workflow orchestration, human-in-the-loop AI agents, WSQ agentic AI course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p>The <strong>Develop Agentic AI Software with Microsoft Agent Framework</strong> course equips learners with the practical skills to design, develop, integrate, and deploy intelligent agentic AI applications using the Microsoft Agent Framework.</p>
<p>Learners will explore the architecture and core components of agentic AI systems, including AI agents, large language models (LLMs), tools, memory, and workflow orchestration. They will learn to apply Microsoft Agent Framework development methodologies and tools to build AI-powered software applications that meet functional and business requirements.</p>
<p>Through hands-on exercises, learners will develop autonomous AI agents capable of performing tasks, invoking tools, managing conversations, and interacting with external systems. They will implement essential programming controls, structured outputs, agent instructions, and human-in-the-loop mechanisms to ensure reliable and controlled agent behaviour.</p>
<p>The course also covers multi-agent collaboration, workflow orchestration, interoperability with APIs and enterprise services, and techniques for testing, debugging, and evaluating agent functionality. Learners will examine how different software components interact to deliver scalable and maintainable agentic AI solutions.</p>
<p>By the end of the course, learners will be able to develop functional agentic AI software applications using Microsoft Agent Framework and produce software design documentation, including agent architecture, workflow diagrams, component specifications, and integration requirements aligned with user specifications.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/microsoft-copilot-series.html">Microsoft Copilot and AI courses</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same five topics.
UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1: Microsoft Agent Framework Fundamentals and Agentic AI Software Architecture","subsecs":[]},{"title":"Topic 2: Developing AI Agents with Microsoft Agent Framework and Development Tools","subsecs":[]},{"title":"Topic 3: Implementing Agent Tools, Memory, Controls and Human-in-the-Loop Features","subsecs":[]},{"title":"Topic 4: Multi-Agent Workflow Orchestration, Integration, Testing and Debugging","subsecs":[]},{"title":"Topic 5: AI Agent Software Design, Architecture and Technical Documentation","subsecs":[]}] -->
<p><strong>Topic 1: Microsoft Agent Framework Fundamentals and Agentic AI Software Architecture</strong></p>
<p><strong>Topic 2: Developing AI Agents with Microsoft Agent Framework and Development Tools</strong></p>
<p><strong>Topic 3: Implementing Agent Tools, Memory, Controls and Human-in-the-Loop Features</strong></p>
<p><strong>Topic 4: Multi-Agent Workflow Orchestration, Integration, Testing and Debugging</strong></p>
<p><strong>Topic 5: AI Agent Software Design, Architecture and Technical Documentation</strong></p>
'
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the Software <li>s; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(value,
       '<li><a href="https://dotnet.microsoft.com/en-us/download" target="_blank">.NET SDK</a>',
       '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a>'),
       '<li>An AI coding assistant with a free tier, e.g. <a href="https://github.com/features/copilot/plans" target="_blank">GitHub Copilot Free</a> in Visual Studio Code</li>',
       '<li>An <a href="https://ai.azure.com/" target="_blank">Azure AI Foundry</a> or <a href="https://platform.openai.com/" target="_blank">OpenAI API</a> account &ndash; pay-as-you-go model credits are required</li>')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok
   AND value NOT LIKE '%ai.azure.com%';

UPDATE catalog_product_entity_text SET value = '<ul><li>Software Developer</li><li>AI Engineer</li><li>Python Developer</li><li>.NET / C# Developer</li><li>Backend Developer</li><li>Full-Stack Developer</li><li>Machine Learning Engineer</li><li>Integration Developer</li><li>Automation Engineer</li><li>Solution Architect (designing agentic AI systems)</li><li>DevOps Engineer (supporting AI application deployment)</li><li>QA / Test Engineer (testing AI agents)</li><li>Technical Product Manager</li><li>IT Consultant</li><li>Tech Start-up Founder</li></ul>'
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang builds agentic AI software every day, and much of his public work is AI agent development on Microsoft&#x27;s agent stack, the line of work that Microsoft Agent Framework now brings together. Among the 300+ public repositories on his GitHub, autogen_tutorial is a hands-on tutorial for building AI agents with Microsoft AutoGen, covering single agents, tools, multi-agent teams and human-in-the-loop workflows; story-creator-autogen-chainlit is a multi-agent story creator in which a person reviews and steers the agents&#x27; drafts; and courseware_generator_autogen turns WSQ skills documents into course proposals, assessments and learning materials through a team of cooperating agents. Other projects show the same patterns outside one framework: text-classifer-rag-multi-agents classifies each query and routes it to a specialised agent, and kacificerpr runs purchase approvals with human-in-the-loop steps by email and chat and exposes a REST and MCP API for external agents. A full-stack AI developer and Agentic AI solution architect, he is a Claude Certified Architect and a Claude Certified Associate, a Microsoft Certified AI Engineer Associate (AI-102) and an AWS Certified Solutions Architect. He is Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd and founder of Tertiary Courses, and holds a PhD in Electrical Engineering from NUS, an MSc in Electrical and Electronic Engineering from NTU and a B.Sc (Hons) in Physics from NUS.</p>
<p>In this course, Dr. Ang teaches learners to develop agentic AI software with Microsoft Agent Framework the way he builds agents in his own projects. Topic 1 covers Microsoft Agent Framework fundamentals and the architecture of agentic AI software: agents, large language models, tools, memory and workflows, and how they map to a functional specification. Topic 2 moves to developing AI agents with Microsoft Agent Framework and its development tools, from agent instructions and conversations to calling external systems. Topic 3 covers agent tools, memory, programming controls, structured outputs and human-in-the-loop features that keep agent behaviour reliable. Topic 4 brings agents together in multi-agent workflow orchestration and covers integration with APIs and enterprise services, then testing, debugging and evaluating what the agents do. Topic 5 covers AI agent software design, architecture and technical documentation, so learners can write the agent architecture, workflow diagrams, component specifications and integration requirements for their own solution. Because his own agents run real approvals, routing and content work, he can show learners where AI agent development goes wrong in practice and how a human-in-the-loop step or a well-defined tool contract fixes it. As an ACTA-certified trainer and DACE-certified curriculum developer, he runs this agentic AI training in Singapore as a progressive hands-on build, and each participant leaves with a working multi-agent application and its design documentation. To see his agent projects, explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>
<p dir="ltr"><strong data-course-bio>Mohamed Afiq:</strong> Mohamed Afiq is an ACLP-certified trainer and software developer with strong expertise in full stack development, including C#, .NET and modern web frameworks. He has built applications from the ground up and has delivered corporate training in programming fundamentals, object-oriented principles and database integration. In his ASP.NET Core training, he focuses on guiding learners through MVC architecture, data binding and building responsive web applications, and his clear, hands-on teaching style makes complex coding workflows easy to understand and apply.

In WSQ - Develop Agentic AI Software with Microsoft Agent Framework, Afiq brings this C# and .NET experience to building AI agents, since Microsoft Agent Framework runs on both .NET and Python. Learners start with the framework&#x27;s fundamentals and the architecture of agentic AI software, then develop AI agents with its development tools and add tools, memory, controls and human-in-the-loop features. They go on to orchestrate multi-agent workflows, integrate them with APIs and services, test and debug them, and document the design. His grounding in object-oriented principles and database integration helps learners structure agents, tools and data access cleanly, so participants leave able to build, test and document a working agentic AI application.</p>
<p dir="ltr"><strong data-course-bio>Noel Lou:</strong> Noel Lou is an ACLP-certified trainer and software developer with extensive experience in mobile and web application development. He is skilled in iOS, Android and .NET technologies and has worked on a wide range of projects across these platforms. In his ASP.NET Core training, Noel introduces learners to the core frameworks and tools for building interactive, user-friendly web applications, and he emphasises practical coding exercises and problem-solving so that participants gain both exam readiness and applied development skills. His developer background means his teaching is grounded in how applications are actually built and maintained.

In WSQ - Develop Agentic AI Software with Microsoft Agent Framework, Noel applies this .NET development experience to agentic AI software, as Microsoft Agent Framework offers a .NET SDK alongside Python. Learners first cover the framework&#x27;s fundamentals and agent architecture, then develop AI agents, add tools, memory, controls and human-in-the-loop steps, and orchestrate multi-agent workflows that call APIs and enterprise services. Noel&#x27;s emphasis on hands-on exercises and problem-solving helps participants test, debug and evaluate what their agents do rather than trusting the output blindly, and the course ends with design documentation that matches the user&#x27;s specification.</p>
<p dir="ltr"><strong data-course-bio>Shahul Hameed Maricar:</strong> Shahul Hameed Maricar is a certified ACLP trainer and MOE instructor with over a decade of experience in systems integration, product design and technical training, with experience spanning multimedia, web technologies and programming. He has developed educational platforms, custom workflows and web-based solutions, and has delivered WSQ and corporate training in programming and CAD applications. His technical skills include Python, JavaScript and C++, and his multidisciplinary background covers embedded systems, mechatronics and industrial design. In his ASP.NET Core courses, Shahul emphasises project-based learning, helping learners apply C# and ASP.NET concepts to real-world scenarios.

In WSQ - Develop Agentic AI Software with Microsoft Agent Framework, Shahul uses this project-based approach to build agentic AI applications with learners. They start with the framework&#x27;s fundamentals and the components of an agentic AI system, develop AI agents with its development tools, then implement tools, memory, controls and human-in-the-loop features. The later topics cover multi-agent workflow orchestration, integration with APIs, testing and debugging, and the design documentation for the finished solution. His focus on secure, well-structured software and practical debugging helps participants verify agent behaviour, so they leave able to deliver a working, documented agentic AI application with confidence.</p>
<p dir="ltr"><strong data-course-bio>Fritz Lim:</strong> Fritz Lim is an ACTA-certified trainer with over a decade of experience in IT and electronics, holding a Bachelor&#x27;s degree in Engineering. He has taught programming and application development to a wide range of learners, from youths to working professionals. With hands-on expertise in cross-platform mobile and web development, he brings a practical, problem-solving approach to software training and has a particular focus on foundational coding concepts and structured application development.

Fritz&#x27;s expertise lies in software and application development, and he brings that grounding to WSQ - Develop Agentic AI Software with Microsoft Agent Framework, which supports both .NET and Python. He starts with the framework&#x27;s fundamentals and the architecture of agentic AI software so learners understand what they are building, then guides them through developing AI agents, adding tools, memory, controls and human-in-the-loop features, and orchestrating multi-agent workflows. Participants test, debug and document their solution step by step, and leave able to read, correct and extend agent code with understanding.</p>'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block SET content = '<p>By end of the course, learners should be able to:</p>
<ul>
<li>LO1: Determine basic software components using Microsoft Agent framework to meet functional specifications.</li>
<li>LO2: Apply Microsoft Agent framework and tools for software creation.</li>
<li>LO3: Select essential controls and features to meet software design requirements.</li>
<li>LO4: Examine the interoperability and functionality of software components.</li>
<li>LO5: Generate design documentation aligned with user specifications.</li>
</ul>', update_time = NOW()
 WHERE identifier = 'course_TGS-2023040477_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- categories
DROP TEMPORARY TABLE IF EXISTS tmp_1460_old;
CREATE TEMPORARY TABLE tmp_1460_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1460_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id IN (4, 352, 414, 425);
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id IN (4, 352, 414, 425);
DELETE FROM core_url_rewrite WHERE product_id = @e AND is_system = 1 AND @ok AND category_id IN (4, 352, 414, 425);

-- New memberships: slot = after the last TGS- course. Base table and storefront index are numbered
-- differently, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1460_cat;
CREATE TEMPORARY TABLE tmp_1460_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1460_cat (category_id, ukey, pos_b, pos_i)
SELECT c.id, c.ukey,
       (SELECT IFNULL(MAX(cp.position), 0) + 1 FROM catalog_category_product cp
          JOIN catalog_product_entity p ON p.entity_id = cp.product_id
         WHERE cp.category_id = c.id AND p.sku LIKE 'TGS-%'),
       (SELECT IFNULL(MAX(ci.position), 0) + 1 FROM catalog_category_product_index ci
          JOIN catalog_product_entity p ON p.entity_id = ci.product_id
         WHERE ci.category_id = c.id AND ci.store_id = @sid AND p.sku LIKE 'TGS-%')
  FROM (SELECT 357 AS id, 'microsoft-copilot-series' AS ukey
        UNION ALL SELECT 11, 'microsoft-software-training'
        UNION ALL SELECT 196, 'wsq-agentic-ai-courses') c
  JOIN catalog_category_entity ce ON ce.entity_id = c.id
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM catalog_category_product x WHERE x.category_id = c.id AND x.product_id = @e);

UPDATE catalog_category_product cp JOIN tmp_1460_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1460_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1460_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1460_cat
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
       'TGS-2023040477 repurposed: Build ASP.NET Web Apps with Vibe Coding -> Develop Agentic AI Software with Microsoft Agent Framework'
  FROM tmp_1460_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1460_old;

-- Product-in-category system rows for the new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1460_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1460_cat;

-- ---------------------------------------------------------------- search redirects
-- ASP.NET / .NET terms go to the funded .NET course, not the new agentic course (SG: funded only).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'web-design-courses.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('web app');

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'wsq-ai-vibe-coding-with-c-sharp.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) <> 'tgs-2023040477'
   AND EXISTS (SELECT 1 FROM (SELECT 1 FROM catalog_product_entity WHERE sku = 'TGS-2023039178') s);

UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Develop Agentic AI Software with Microsoft Agent Framework' AS q
        UNION ALL SELECT 'WSQ - Develop Agentic AI Software with Microsoft Agent Framework'
        UNION ALL SELECT 'Microsoft Agent Framework'
        UNION ALL SELECT 'Microsoft Agent Framework course') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
