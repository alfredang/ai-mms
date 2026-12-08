-- 1984: TGS-2024042306 "WSQ - IT Automation with Google Apps Script"
--       -> "WSQ - Build a Professional RAG Chatbot with n8n" (owner request, 8 Dec 2026)
--
-- REPURPOSE in place (entity 844). SKU unchanged, stays WSQ: the seven funding tags, price, duration
-- (16h / 2 sessions), schedule options, trainers, and the funding / skills-framework / certification /
-- brochure cms_blocks are left alone. The TSC is unchanged (Applications Integration ICT-DIT-3003-1.1):
-- the supplied LOs are the registered LOs with the tool name removed, so this is a tool swap
-- (Google Apps Script -> n8n). PROBED on SG prod before writing.
--   * name (keeps the "WSQ - " prefix), url_key / url_path (wsq-it-automation-with-google-apps-script ->
--     wsq-build-a-professional-rag-chatbot-with-n8n; the wsq- prefix keeps it apart from the non-WSQ twin
--     C978 build-rag-chatbot-with-n8n), meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label
--   * course_image_url -> new R2 cover, same 7 badges:
--     course-covers/TGS-2024042306-20261208-133007.png (177907 bytes, HTTP 200 checked)
--   * short_description (About), description (4 topics + LSN_DATA marker)
--   * learning_outcomes cms_block -> the supplied LO1-LO4
--   * prerequisite Software list: n8n Cloud (was Google account + Google Apps Script); rest untouched
--   * whoshouldattend: "Google Apps Script Developer" -> "AI Chatbot Developer"
--   * trainerprofile: the five "In IT Automation with Google Apps Script" course paragraphs -> the new
--     course. Career-history paragraphs stay.
--   * categories: OUT of 240 "Google Apps Script" (inactive). IN to 252 AI Courses, 189 Agentic AI Series,
--     282 n8n AI Automations, 325 WSQ AI Courses, 196 WSQ Agentic AI Courses (where the WSQ n8n sibling
--     TGS-2023035977 sits; appended). Kept: 3, 15, 55, 202, 292, 301, 432.
--   * URL rewrites: system rows renamed in place (mig 1620 pattern); the dropped-category system row
--     deleted; every old path 301s to the new bare slug; legacy 301s flattened to one hop; system rows
--     added for the five new categories.
--   * up-sells: the two WSQ n8n courses added; the two Google practice-exam products no longer
--     recommend this course.
--   * twin C978 "Build a RAG Chatbot with n8n" Funding block -> this course (was the 3-day
--     TGS-2023035977). C978 runs 1 day, this course 2 days, so the schedule-template rule does not apply.
--   * search redirects: the course code -> new slug; every other term that pointed at the old page
--     (Google Apps Script / IT automation intent, no course teaches Apps Script now) -> the RPA & IT
--     automation category; "RAG" / "rag chatbot" / "build a rag chatbot" -> the new page (only where
--     they still hold the funded-courses fallback).
--
-- Not touched: upsells / related already on the page (automation and integration courses), learner
-- reviews, the brochure PDF (regenerated separately), disabled C187's funding block.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2024042306' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old_slug  := 'wsq-it-automation-with-google-apps-script';
SET @new_slug  := 'wsq-build-a-professional-rag-chatbot-with-n8n';
SET @old := CONCAT(@old_slug, '.html');
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Build a Professional RAG Chatbot with n8n';
SET @new_name  := 'WSQ - Build a Professional RAG Chatbot with n8n';

-- ---------------------------------------------------------------- varchar attrs
SET @a_name  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='name'             AND entity_type_id=@et);
SET @a_url   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_key'          AND entity_type_id=@et);
SET @a_upath := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='url_path'         AND entity_type_id=@et);
SET @a_mt    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_title'       AND entity_type_id=@et);
SET @a_md    := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_description' AND entity_type_id=@et AND backend_type='varchar');
SET @a_ciu   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='course_image_url' AND entity_type_id=@et);

UPDATE catalog_product_entity_varchar SET value = @new_name
 WHERE attribute_id = @a_name AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new_slug
 WHERE attribute_id = @a_url AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar SET value = @new
 WHERE attribute_id = @a_upath AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_varchar
   SET value = 'Funded up to 70% WSQ Build a Professional RAG Chatbot with n8n Course | Tertiary Courses Singapore'
 WHERE attribute_id = @a_mt AND entity_id = @e AND @ok;

-- varchar(255): 157 chars.
UPDATE catalog_product_entity_varchar
   SET value = 'Build a RAG chatbot with n8n: AI agents, webhooks, vector databases and a website chat widget. Up to 70% WSQ funding; SkillsFuture Credit and UTAP claimable.'
 WHERE attribute_id = @a_md AND entity_id = @e AND @ok;

-- Cover alt text keeps the shape it had: the full name.
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   SET v.value = @new_name
 WHERE v.entity_id = @e AND @ok AND a.entity_type_id = @et
   AND a.attribute_code IN ('image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_name
 WHERE m.entity_id = @e AND @ok;

INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @et, @a_ciu, 0, @e,
       'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2024042306-20261208-133007.png'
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
   SET value = 'RAG chatbot course, n8n training Singapore, retrieval-augmented generation, n8n AI agents, vector database, WSQ RAG chatbot course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<p><strong>Build a Professional RAG Chatbot with n8n</strong> is a hands-on course designed to equip participants with the practical skills to develop and deploy intelligent AI chatbots powered by <strong>Retrieval-Augmented Generation (RAG)</strong> using <strong>n8n</strong>, a low-code workflow automation platform.</p>',
     '<p>Participants will explore the fundamental concepts of RAG architecture, large language models (LLMs), embeddings, vector databases, document chunking and knowledge retrieval. They will learn how to transform organisational documents and business information into searchable knowledge bases, enabling AI chatbots to generate accurate, context-aware and relevant responses while reducing AI hallucinations.</p>',
     '<p>Through practical hands-on exercises, participants will build end-to-end RAG workflows, configure AI agents with conversational memory, integrate vector databases, optimise retrieval performance and apply prompt engineering techniques to improve response quality. Participants will also learn to deploy and integrate professional AI chatbot interfaces into websites and business applications.</p>',
     '<p>By the end of the course, participants will be equipped with the skills to design, develop, test and deploy RAG-powered chatbots for real-world business applications, including customer support, internal knowledge management, product enquiries, employee assistance and business operations.</p>',
     '<p>This course is suitable for business professionals, IT practitioners, AI enthusiasts and digital transformation specialists seeking to leverage low-code AI technologies to enhance operational efficiency and customer experience, without requiring extensive programming knowledge.</p>')
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same four topics.
UPDATE catalog_product_entity_text
   SET value = CONCAT(
     '<!-- LSN_DATA: [',
       '{"title":"Topic 1: AI Agent and Webhook","subsecs":[]},',
       '{"title":"Topic 2: Chatbot with an AI Agent on the Website","subsecs":[]},',
       '{"title":"Topic 3: RAG: Add Knowledge to the Website Chatbot","subsecs":[]},',
       '{"title":"Topic 4: Multi-Agent System: a Classifier Routes to Agents with Their Own RAG","subsecs":[]}] -->\n',
     '<p><strong>Topic 1: AI Agent and Webhook</strong></p>\n',
     '<p><strong>Topic 2: Chatbot with an AI Agent on the Website</strong></p>\n',
     '<p><strong>Topic 3: RAG: Add Knowledge to the Website Chatbot</strong></p>\n',
     '<p><strong>Topic 4: Multi-Agent System: a Classifier Routes to Agents with Their Own RAG</strong></p>\n')
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the two Software <li>s; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<li><a href="https://accounts.google.com/signup" target="_blank">A free Google account</a></li>',
       '<li><a href="https://n8n.io/" target="_blank">n8n Cloud</a> &ndash; free trial</li>')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(value,
       CONCAT(CHAR(13,10), '<li><a href="https://script.google.com/" target="_blank">Google Apps Script</a> &ndash; free, runs in the browser</li>'), ''),
       CONCAT(CHAR(10), '<li><a href="https://script.google.com/" target="_blank">Google Apps Script</a> &ndash; free, runs in the browser</li>'), ''),
       '<li><a href="https://script.google.com/" target="_blank">Google Apps Script</a> &ndash; free, runs in the browser</li>', '')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value, '<li>Google Apps Script Developer</li>', '<li>AI Chatbot Developer</li>')
 WHERE attribute_id = @a_who AND entity_id = @e AND @ok;

-- Course paragraphs only (one per trainer); career-history paragraphs are facts and stay.
UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<p>In &ldquo;IT Automation with Google Apps Script,&rdquo; Woei Ming teaches participants how to leverage Google Apps Script to automate repetitive tasks, enhance collaboration, and build intelligent workflows. His sessions emphasize practical coding, API integration, and data handling within Google Sheets, Drive, and Gmail. By bridging programming concepts with real-world automation use cases, he empowers learners to create efficient, scalable, and data-driven solutions across organizational workflows.</p>',
       '<p>In &ldquo;Build a Professional RAG Chatbot with n8n,&rdquo; Woei Ming teaches participants how to build AI agents and RAG workflows in n8n, from webhooks and document chunking to embeddings and vector stores. His sessions emphasize hands-on workflow building, API integration, and retrieval tuning, so that the chatbot answers from an organisation&rsquo;s own documents. By linking AI concepts to real business use cases, he helps learners deliver accurate, well-tested chatbots for customer support and internal knowledge management.</p>')
 WHERE attribute_id = @a_tp AND entity_id = @e AND store_id = 0 AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<p>In &ldquo;IT Automation with Google Apps Script,&rdquo; Hwee Theng guides learners through building intelligent, automated business workflows within Google Workspace. Her sessions focus on integrating Apps Script with APIs, cloud services, and data visualization tools. By combining technical depth with strategic understanding, she equips professionals to design scalable automation systems that enhance productivity and decision-making efficiency.</p>',
       '<p>In &ldquo;Build a Professional RAG Chatbot with n8n,&rdquo; Hwee Theng guides learners through designing RAG chatbots that turn business documents into searchable knowledge bases. Her sessions focus on connecting n8n AI agents to APIs, vector databases, and website chat interfaces. By combining technical depth with strategic understanding, she equips professionals to plan, test, and deploy chatbots that improve customer experience and operational efficiency.</p>')
 WHERE attribute_id = @a_tp AND entity_id = @e AND store_id = 0 AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<p>In &ldquo;IT Automation with Google Apps Script,&rdquo; Siew Yee focuses on developing automation solutions that improve efficiency and collaboration across teams. His sessions cover workflow automation, Google Workspace integration, and data reporting. With a strong emphasis on practical implementation, he helps learners master Apps Script for automating everyday business operations and optimizing organizational performance.</p>',
       '<p>In &ldquo;Build a Professional RAG Chatbot with n8n,&rdquo; Siew Yee focuses on applying RAG chatbots to real business operations, from customer support to employee assistance. His sessions cover integrating n8n workflows with business applications, verifying that each connected module works, and resolving integration issues. With a strong emphasis on practical implementation, he helps learners deploy chatbots that deliver clear value across teams.</p>')
 WHERE attribute_id = @a_tp AND entity_id = @e AND store_id = 0 AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<p>In &ldquo;IT Automation with Google Apps Script,&rdquo; Truman teaches participants how to implement automation workflows that connect Google Workspace tools with enterprise applications. His sessions highlight advanced scripting, API orchestration, and best practices for managing large-scale automation systems. Through a hands-on and systems-driven approach, he enables learners to develop efficient, maintainable automation solutions that streamline organizational workflows.</p>',
       '<p>In &ldquo;Build a Professional RAG Chatbot with n8n,&rdquo; Truman teaches participants how to connect n8n workflows with websites and enterprise applications through webhooks and APIs. His sessions highlight multi-agent design, where a classifier routes each question to an agent with its own knowledge base, and good practice for testing and maintaining the system. Through a hands-on and systems-driven approach, he enables learners to build reliable, maintainable chatbot solutions.</p>')
 WHERE attribute_id = @a_tp AND entity_id = @e AND store_id = 0 AND @ok;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value,
       '<p>In &ldquo;IT Automation with Google Apps Script,&rdquo; James introduces participants to automating digital tasks and integrating productivity tools using Apps Script. His sessions focus on building practical automations in Google Sheets, Drive, and Gmail, along with script-based reporting and scheduling. By blending creativity with technical proficiency, he helps learners design smart, automated workflows that improve efficiency and enhance collaboration across teams.</p>',
       '<p>In &ldquo;Build a Professional RAG Chatbot with n8n,&rdquo; James introduces participants to building AI chatbots with the low-code visual editor in n8n. His sessions focus on setting up AI agents with conversational memory, adding a knowledge base, and placing the chat interface on a website. By blending creativity with technical clarity, he helps learners design chatbots that are easy to use and helpful to customers and colleagues.</p>')
 WHERE attribute_id = @a_tp AND entity_id = @e AND store_id = 0 AND @ok;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block
   SET content = CONCAT(
     '<p>By end of the course, learners should be able to:</p>\n<ul>\n',
     '<li>LO1: Identify and assess opportunities to connect various applications.</li>\n',
     '<li>LO2: Integrate data and function across multiple applications.</li>\n',
     '<li>LO3: Verify the functioning of various modules connected.</li>\n',
     '<li>LO4: Identify issues on application integration and implement modification.</li>\n</ul>'),
       update_time = NOW()
 WHERE identifier = 'course_TGS-2024042306_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- twin C978 funding link
UPDATE cms_block
   SET content = REPLACE(REPLACE(content,
       'https://www.tertiarycourses.com.sg/wsq-agentic-ai-automation-with-n8n.html',
       'https://www.tertiarycourses.com.sg/wsq-build-a-professional-rag-chatbot-with-n8n.html'),
       'WSQ - Agentic AI Automation with n8n', 'WSQ - Build a Professional RAG Chatbot with n8n'),
       update_time = NOW()
 WHERE identifier = 'course_C978_funding_and_grant' AND @ok;

-- ---------------------------------------------------------------- categories
DELETE FROM catalog_category_product       WHERE product_id = @e AND @ok AND category_id = 240;
DELETE FROM catalog_category_product_index WHERE product_id = @e AND @ok AND category_id = 240;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT ce.entity_id, @e,
       (SELECT IFNULL(MAX(x.position), 0) + 1 FROM (SELECT category_id, position, product_id FROM catalog_category_product) x
         WHERE x.category_id = ce.entity_id AND x.product_id <> @e)
  FROM catalog_category_entity ce
 WHERE @ok AND ce.entity_id IN (189, 196, 252, 282, 325);

INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT cp.category_id, cp.product_id, cp.position, 1, @sid, 4 FROM catalog_category_product cp
 WHERE @ok AND cp.product_id = @e AND cp.category_id IN (189, 196, 252, 282, 325)
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_844_old;
CREATE TEMPORARY TABLE tmp_844_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_844_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- Dropped category: its system row goes. Its old path still 301s below, to the bare slug.
DELETE FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok AND category_id = 240;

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
       'TGS-2024042306 repurposed: IT Automation with Google Apps Script -> Build a Professional RAG Chatbot with n8n'
  FROM tmp_844_old o;

DROP TEMPORARY TABLE IF EXISTS tmp_844_old;

-- Product-in-category system rows for the five new categories (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, c.id, @e, CONCAT('product/', @e, '/', c.id), CONCAT(c.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', c.id), 1
  FROM (SELECT 252 AS id, 'artificial-intelligence-courses' AS ukey
        UNION ALL SELECT 189, 'agentic-ai-series'
        UNION ALL SELECT 282, 'n8n-ai-automations-courses'
        UNION ALL SELECT 325, 'wsq-ai-courses'
        UNION ALL SELECT 196, 'wsq-agentic-ai-courses') c
  JOIN catalog_category_product cp ON cp.category_id = c.id AND cp.product_id = @e
 WHERE @ok;

-- ---------------------------------------------------------------- up-sells
INSERT IGNORE INTO catalog_product_link (product_id, linked_product_id, link_type_id)
SELECT @e, p.entity_id, 4 FROM catalog_product_entity p
 WHERE @ok AND TRIM(p.sku) IN ('TGS-2023035977', 'TGS-2024052081')
   AND NOT EXISTS (SELECT 1 FROM (SELECT product_id, linked_product_id, link_type_id FROM catalog_product_link) l
                    WHERE l.product_id = @e AND l.linked_product_id = p.entity_id AND l.link_type_id = 4);

-- The two Google practice-exam products recommended this course for its Google content.
DELETE l FROM catalog_product_link l
  JOIN catalog_product_entity_varchar n ON n.entity_id = l.product_id AND n.attribute_id = @a_name AND n.store_id = 0
 WHERE @ok AND l.linked_product_id = @e AND l.link_type_id = 4
   AND n.value IN ('Google Professional Machine Learning Engineer Training Practice Exams',
                   'Google Associate Cloud Engineer Practice Exams');

-- ---------------------------------------------------------------- search redirects
SET @old_url := CONCAT('https://www.tertiarycourses.com.sg/', @old);
SET @new_url := CONCAT('https://www.tertiarycourses.com.sg/', @new);

UPDATE catalogsearch_query
   SET redirect = @new_url
 WHERE redirect = @old_url AND @ok AND query_text = 'TGS-2024042306';

UPDATE catalogsearch_query
   SET redirect = 'https://www.tertiarycourses.com.sg/rpa-api-it-automation-courses.html'
 WHERE redirect = @old_url AND @ok;

UPDATE catalogsearch_query
   SET redirect = @new_url
 WHERE @ok AND query_text IN ('RAG', 'rag chatbot', 'build a rag chatbot')
   AND redirect = 'https://www.tertiarycourses.com.sg/wsq-funded-courses.html';
