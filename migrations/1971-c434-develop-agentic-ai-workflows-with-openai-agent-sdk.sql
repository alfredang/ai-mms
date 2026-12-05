-- 1971: C434 "AI for Cyber Security" -> "Develop Agentic AI Workflows with OpenAI Agent SDK" (owner request, 2 Dec 2026),
--       the non-WSQ twin of TGS-2024042309 "WSQ - Develop AI Agents with OpenAI Agent Development Kit" (2 days, courseware v8.8).
--
--   * name, image labels, meta_title (bare, SG non-WSQ), meta_description, meta_keyword (no funding words)
--   * url_key ai-for-cyber-security -> develop-agentic-ai-workflows-with-openai-agent-sdk; url_path set at store 0
--   * rewrites: kept system rows renamed in place; a 301 from every old path; dropped-category rows and older
--     custom redirects into them go to the bare new slug (no chains); codex-ai-series/ system row added
--   * short_description, description (the WSQ course's five topics), whoshouldattend, software list in prerequisite
--   * trainerprofile: the three "In AI for Cyber Security" course paragraphs (Dr. Ang's rewritten, Truman Ng's and
--     Muhammed Siraj's removed; career paragraphs kept)
--   * course_image_url -> new cover (MMD_CourseImage_Model_Cover, no funding chips), HTTP 200 checked
--   * categories: OUT of 151 Networking, 161 Cyber Security, 214 AI Security Series, 384 Pentest & Ethical Hacking;
--     IN to 283 Codex AI Series (appended after the existing C-block). Kept: 3, 55, 252.
--   * up-sells: cyber security courses -> the WSQ twin and the Codex AI Series courses
--   * Funding Options card (course_C434_funding_and_grant) -> the WSQ twin TGS-2024042309
--   * search redirects c434 / c0434 follow the course
-- Schedule template (B07 -> B13, same code as WSQ-B13) is switched through CoursesaveController, not here.
-- MY / GH carry C434 too: their copy was written DB-only on each partner server (seo-meta.md).
-- Guarded to the SG instance; keyed on SKU C434. Idempotent: re-runnable.

SET @e := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'C434' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @old := 'ai-for-cyber-security.html';
SET @new := 'develop-agentic-ai-workflows-with-openai-agent-sdk.html';
SET @a_name := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'name');
SET @a_url_key := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_key');
SET @a_url_path := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_path');
SET @a_meta_title := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_title');
SET @a_meta_description := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_description');
SET @a_meta_keyword := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_keyword');
SET @a_short_description := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'short_description');
SET @a_description := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'description');
SET @a_course_image_url := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'course_image_url');
SET @a_image_label := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'image_label');
SET @a_small_image_label := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'small_image_label');
SET @a_thumbnail_label := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'thumbnail_label');
SET @a_whoshouldattend := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'whoshouldattend');
SET @a_prerequisite := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'prerequisite');
SET @a_trainerprofile := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'trainerprofile');

-- 1. Varchar attributes at store 0 (store-view overrides removed so they cannot shadow it)
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, v.a, 0, @e, v.val FROM (
          SELECT @a_name AS a, 'Develop Agentic AI Workflows with OpenAI Agent SDK' AS val
    UNION ALL SELECT @a_url_key, 'develop-agentic-ai-workflows-with-openai-agent-sdk'
    UNION ALL SELECT @a_url_path, 'develop-agentic-ai-workflows-with-openai-agent-sdk.html'
    UNION ALL SELECT @a_meta_title, 'Develop Agentic AI Workflows with OpenAI Agent SDK'
    UNION ALL SELECT @a_meta_description, 'OpenAI Agents SDK course: build agents with Codex, from a hand-written agentic loop to Agent and Runner, RAG with Chroma, guardrails, MCP and multi-agent teams.'
    UNION ALL SELECT @a_course_image_url, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/C434-20261202-075618.png'
    UNION ALL SELECT @a_image_label, 'Develop Agentic AI Workflows with OpenAI Agent SDK'
    UNION ALL SELECT @a_small_image_label, 'Develop Agentic AI Workflows with OpenAI Agent SDK'
    UNION ALL SELECT @a_thumbnail_label, 'Develop Agentic AI Workflows with OpenAI Agent SDK'
) v WHERE @ok AND v.a IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar WHERE @ok AND entity_id = @e AND store_id <> 0
   AND attribute_id IN (@a_name, @a_url_key, @a_url_path, @a_meta_title, @a_meta_description, @a_course_image_url, @a_image_label, @a_small_image_label, @a_thumbnail_label);

-- 2. Text attributes at store 0
INSERT INTO catalog_product_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, t.a, 0, @e, t.val FROM (
          SELECT @a_meta_keyword AS a, 'OpenAI Agents SDK course, agentic AI training Singapore, agentic AI workflows, OpenAI Codex, RAG with Chroma, AI agent guardrails, MCP server, multi-agent system' AS val
    UNION ALL SELECT @a_short_description, '<p><strong>Develop Agentic AI Workflows with OpenAI Agent SDK</strong> is a two-day, hands-on course in which you build AI agents the way developers now work: you describe the change, <strong>Codex</strong> writes the code, and you read, run and test it. Every lab adds a piece to one project: Luma, the customer support agent and website chatbot of CasaLuma Home, a fictional online shop.</p>\n<p>You start with the idea everything else rests on. You write the agentic loop by hand, a model that keeps calling web search and Wikipedia tools until it has an answer, then hand that loop to the <strong>OpenAI Agents SDK</strong>, where Agent holds it and Runner runs it. Next you ground Luma''s answers with <strong>RAG</strong>: upload the shop''s policies to a vector store, search them with Chroma, cut chunks where the meaning changes and re-rank the results.</p>\n<p>Then you protect it. You watch a prompt injection, a jailbreak and a data leak land on Luma, and stop each one with input, output and tool <strong>guardrails</strong>. You reuse tools through the <strong>Model Context Protocol (MCP)</strong>, plugging in a third-party MCP server and turning your own tools into one. Finally you build a <strong>multi-agent system</strong>: a coordinator that splits the task, hands off to specialists and calls agents as tools, ending with a research team that writes a formatted report, every step traced.</p>\n<p>Each topic opens with a live simulator, so you see the agent''s steps before you write any code, then moves through short labs to a full demo you rebuild yourself. No prior agent experience is needed; Codex does most of the typing.</p>\n<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/codex-ai-series.html">Codex AI training</a>.</p>'
    UNION ALL SELECT @a_description, '<!-- LSN_DATA: [{"title": "Topic 1: Create your first agentic loop with the OpenAI SDK", "subsecs": [{"title": "Send a prompt, then build a chatbot that remembers the conversation", "links": []}, {"title": "Give the model tools: web search with Firecrawl and Wikipedia", "links": []}, {"title": "Write the agentic loop by hand", "links": []}, {"title": "Hand the loop to Agent and Runner in the OpenAI Agents SDK", "links": []}, {"title": "Demo: the CasaLuma customer resolution agent and shop chatbot", "links": []}]}, {"title": "Topic 2: Ground the agent''s responses with RAG", "subsecs": [{"title": "Embeddings, vector stores and semantic search", "links": []}, {"title": "Upload a policy to a vector store and build the RAG", "links": []}, {"title": "Improve the chunking and re-rank the search results", "links": []}, {"title": "Demo: a RAG chatbot over CasaLuma''s policies with Chroma", "links": []}]}, {"title": "Topic 3: Protect your agentic system with guardrails", "subsecs": [{"title": "Prompt injection, jailbreaks and data leaks: watch them land", "links": []}, {"title": "Input guardrails that block direct and indirect prompt injection", "links": []}, {"title": "Output guardrails that stop personal data leaking out", "links": []}, {"title": "Demo: tool guardrails that stop an over-limit refund", "links": []}]}, {"title": "Topic 4: Reuse tools with MCP", "subsecs": [{"title": "What the Model Context Protocol is and why it saves work", "links": []}, {"title": "Plug a third-party MCP server into the model", "links": []}, {"title": "Turn your tools into an MCP server and give it to an agent", "links": []}, {"title": "Demo: one MCP server for two agent frameworks", "links": []}]}, {"title": "Topic 5: Build a multi-agent system", "subsecs": [{"title": "Hub-and-spoke design and task decomposition", "links": []}, {"title": "Handoffs and agents as tools", "links": []}, {"title": "Demo: a multi-agent research team that writes a report", "links": []}, {"title": "Traceability: see every step the agents and Codex took", "links": []}]}] -->\n<p><strong>Topic 1: Create your first agentic loop with the OpenAI SDK</strong></p>\n<p><em>Send a prompt, then build a chatbot that remembers the conversation</em></p>\n<p><em>Give the model tools: web search with Firecrawl and Wikipedia</em></p>\n<p><em>Write the agentic loop by hand</em></p>\n<p><em>Hand the loop to Agent and Runner in the OpenAI Agents SDK</em></p>\n<p><em>Demo: the CasaLuma customer resolution agent and shop chatbot</em></p>\n<p><strong>Topic 2: Ground the agent''s responses with RAG</strong></p>\n<p><em>Embeddings, vector stores and semantic search</em></p>\n<p><em>Upload a policy to a vector store and build the RAG</em></p>\n<p><em>Improve the chunking and re-rank the search results</em></p>\n<p><em>Demo: a RAG chatbot over CasaLuma''s policies with Chroma</em></p>\n<p><strong>Topic 3: Protect your agentic system with guardrails</strong></p>\n<p><em>Prompt injection, jailbreaks and data leaks: watch them land</em></p>\n<p><em>Input guardrails that block direct and indirect prompt injection</em></p>\n<p><em>Output guardrails that stop personal data leaking out</em></p>\n<p><em>Demo: tool guardrails that stop an over-limit refund</em></p>\n<p><strong>Topic 4: Reuse tools with MCP</strong></p>\n<p><em>What the Model Context Protocol is and why it saves work</em></p>\n<p><em>Plug a third-party MCP server into the model</em></p>\n<p><em>Turn your tools into an MCP server and give it to an agent</em></p>\n<p><em>Demo: one MCP server for two agent frameworks</em></p>\n<p><strong>Topic 5: Build a multi-agent system</strong></p>\n<p><em>Hub-and-spoke design and task decomposition</em></p>\n<p><em>Handoffs and agents as tools</em></p>\n<p><em>Demo: a multi-agent research team that writes a report</em></p>\n<p><em>Traceability: see every step the agents and Codex took</em></p>\n'
    UNION ALL SELECT @a_whoshouldattend, '<ul>\n<li>Software Developers and Engineers</li>\n<li>AI and Machine Learning Engineers</li>\n<li>Data Scientists and Data Analysts</li>\n<li>Solution Architects and Technical Leads</li>\n<li>IT Professionals building AI applications</li>\n<li>Product Managers working on AI products</li>\n</ul>'
) t WHERE @ok AND t.a IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_text WHERE @ok AND entity_id = @e AND store_id <> 0
   AND attribute_id IN (@a_meta_keyword, @a_short_description, @a_description, @a_whoshouldattend);

-- 3. Software list in the prerequisite attribute (exact old line only)
UPDATE catalog_product_entity_text SET value = REPLACE(value, '<li>A free account on a generative AI assistant of your choice, e.g. <a href="https://chatgpt.com/" target="_blank">ChatGPT</a>, <a href="https://gemini.google.com/" target="_blank">Google Gemini</a> or <a href="https://copilot.microsoft.com/" target="_blank">Microsoft Copilot</a> (the free tier is sufficient)</li>', '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a> - free</li>\n<li><a href="https://code.visualstudio.com/download" target="_blank">Visual Studio Code</a> - free</li>\n<li>Codex, in the ChatGPT desktop app or the Codex extension for Visual Studio Code</li>\n<li><a href="https://platform.openai.com/" target="_blank">An OpenAI API account</a> - pay-as-you-go API credits are required</li>\n<li>A free <a href="https://www.firecrawl.dev/" target="_blank">Firecrawl</a> API key for the web search lab</li>')
 WHERE @ok AND entity_id = @e AND attribute_id = @a_prerequisite AND LOCATE('<li>A free account on a generative AI assistant of your choice, e.g. <a href="https://chatgpt.com/" target="_blank">ChatGPT</a>, <a href="https://gemini.google.com/" target="_blank">Google Gemini</a> or <a href="https://copilot.microsoft.com/" target="_blank">Microsoft Copilot</a> (the free tier is sufficient)</li>', value) > 0;
UPDATE catalog_product_entity_text SET value = REPLACE(value, '<li>A free account on a generative AI assistant of your choice, e.g. <a href="https://chatgpt.com/" rel="noopener" target="_blank">ChatGPT</a>, <a href="https://gemini.google.com/" rel="noopener" target="_blank">Google Gemini</a> or <a href="https://copilot.microsoft.com/" rel="noopener" target="_blank">Microsoft Copilot</a> (confirm the required account tier with the trainer)</li>', '<li><a href="https://www.python.org/downloads/" target="_blank">Python 3</a> - free</li>\n<li><a href="https://code.visualstudio.com/download" target="_blank">Visual Studio Code</a> - free</li>\n<li>Codex, in the ChatGPT desktop app or the Codex extension for Visual Studio Code</li>\n<li><a href="https://platform.openai.com/" target="_blank">An OpenAI API account</a> - pay-as-you-go API credits are required</li>\n<li>A free <a href="https://www.firecrawl.dev/" target="_blank">Firecrawl</a> API key for the web search lab</li>')
 WHERE @ok AND entity_id = @e AND attribute_id = @a_prerequisite AND LOCATE('<li>A free account on a generative AI assistant of your choice, e.g. <a href="https://chatgpt.com/" rel="noopener" target="_blank">ChatGPT</a>, <a href="https://gemini.google.com/" rel="noopener" target="_blank">Google Gemini</a> or <a href="https://copilot.microsoft.com/" rel="noopener" target="_blank">Microsoft Copilot</a> (confirm the required account tier with the trainer)</li>', value) > 0;

-- 4. Trainer bios: the old course paragraph runs from its opening words to the closing </p>
UPDATE catalog_product_entity_text
   SET value = CONCAT(LEFT(value, LOCATE('In AI for Cyber Security, Dr. Ang', value) - 1), 'In Develop Agentic AI Workflows with OpenAI Agent SDK, Dr. Ang takes learners from a hand-written agentic loop to Agent and Runner in the OpenAI Agents SDK, drawing on the agents and RAG pipelines he builds as an agentic AI solution architect. Learners describe each change to Codex, then read, run and test what it writes: a RAG agent grounded in a shop&#x27;s policies, input, output and tool guardrails that stop prompt injection and data leaks, tools shared through the Model Context Protocol, and a multi-agent research team. He brings the security habits of his own projects to the guardrails topic and stresses tracing, so learners can see every step an agent takes before they trust it. Explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/',
                      SUBSTRING(value, LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Dr. Ang', value))))
 WHERE @ok AND entity_id = @e AND attribute_id = @a_trainerprofile
   AND LOCATE('In AI for Cyber Security, Dr. Ang', value) > 0 AND LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Dr. Ang', value)) > 0;
UPDATE catalog_product_entity_text
   SET value = CONCAT(LEFT(value, LOCATE('In AI for Cyber Security, Truman', value) - 1), '',
                      SUBSTRING(value, LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Truman', value))))
 WHERE @ok AND entity_id = @e AND attribute_id = @a_trainerprofile
   AND LOCATE('In AI for Cyber Security, Truman', value) > 0 AND LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Truman', value)) > 0;
UPDATE catalog_product_entity_text
   SET value = CONCAT(LEFT(value, LOCATE('In AI for Cyber Security, Muhammed', value) - 1), '',
                      SUBSTRING(value, LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Muhammed', value))))
 WHERE @ok AND entity_id = @e AND attribute_id = @a_trainerprofile
   AND LOCATE('In AI for Cyber Security, Muhammed', value) > 0 AND LOCATE('</p>', value, LOCATE('In AI for Cyber Security, Muhammed', value)) > 0;

-- 5. URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_c434_sys;
CREATE TEMPORARY TABLE tmp_c434_sys AS
SELECT request_path, category_id FROM core_url_rewrite
 WHERE @ok AND product_id = @e AND store_id = @sid AND is_system = 1 AND request_path LIKE CONCAT('%', @old);
-- (a) older custom redirects that land on an old path: dropped-category targets -> bare new slug, others -> same path on the new slug
UPDATE core_url_rewrite c
  LEFT JOIN tmp_c434_sys s ON s.request_path = c.target_path
   SET c.target_path = IF(s.category_id IN (151, 161, 214, 384), @new,
                          CONCAT(LEFT(c.target_path, CHAR_LENGTH(c.target_path) - CHAR_LENGTH(@old)), @new))
 WHERE @ok AND c.store_id = @sid AND c.is_system = 0 AND c.options LIKE '%R%'
   AND (c.target_path = @old OR c.target_path LIKE CONCAT('%/', @old));
-- (b) dropped categories: their system rows become 301s to the bare new slug
UPDATE core_url_rewrite
   SET is_system = 0, options = 'RP', id_path = CONCAT('c434-retitle/', id_path), target_path = @new,
       description = 'C434 retitled AI for Cyber Security -> Develop Agentic AI Workflows with OpenAI Agent SDK'
 WHERE @ok AND product_id = @e AND store_id = @sid AND is_system = 1 AND category_id IN (151, 161, 214, 384);
-- (c) kept system rows renamed in place, then a 301 from each old path
UPDATE core_url_rewrite
   SET request_path = CONCAT(LEFT(request_path, CHAR_LENGTH(request_path) - CHAR_LENGTH(@old)), @new)
 WHERE @ok AND product_id = @e AND store_id = @sid AND is_system = 1
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system, options, description)
SELECT r.store_id, r.category_id, r.product_id, CONCAT('c434-retitle/', r.id_path),
       CONCAT(LEFT(r.request_path, CHAR_LENGTH(r.request_path) - CHAR_LENGTH(@new)), @old), r.request_path, 0, 'RP',
       'C434 retitled AI for Cyber Security -> Develop Agentic AI Workflows with OpenAI Agent SDK'
  FROM (SELECT * FROM core_url_rewrite WHERE @ok AND product_id = @e AND store_id = @sid AND is_system = 1
          AND IFNULL(category_id, 0) <> 283
          AND (request_path = @new OR request_path LIKE CONCAT('%/', @new))) r;
-- (d) Codex AI Series product-in-category system row
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, 283, @e, CONCAT('product/', @e, '/283'), CONCAT('codex-ai-series/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/283'), 1
  FROM catalog_category_entity ce WHERE @ok AND ce.entity_id = 283;
DROP TEMPORARY TABLE IF EXISTS tmp_c434_sys;

-- 6. Categories: out of the security / networking listings, into the Codex AI Series (appended)
DELETE FROM catalog_category_product WHERE @ok AND product_id = @e AND category_id IN (151, 161, 214, 384);
DELETE FROM catalog_category_product_index WHERE @ok AND product_id = @e AND category_id IN (151, 161, 214, 384);
SET @cpos := (SELECT IFNULL(MAX(position), 0) + 1 FROM catalog_category_product WHERE category_id = 283 AND product_id <> @e);
INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT 283, @e, @cpos FROM catalog_category_entity WHERE @ok AND entity_id = 283;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT cp.category_id, cp.product_id, cp.position, 1, @sid, 4 FROM catalog_category_product cp
 WHERE @ok AND cp.product_id = @e AND cp.category_id = 283
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;

-- 7. Up-sells
DELETE l FROM catalog_product_link l JOIN catalog_product_entity p ON p.entity_id = l.linked_product_id
 WHERE @ok AND l.product_id = @e AND l.link_type_id = 4 AND TRIM(p.sku) NOT IN ('TGS-2024042309', 'TGS-2023041081', 'C695', 'C989', 'C427');
INSERT IGNORE INTO catalog_product_link (product_id, linked_product_id, link_type_id)
SELECT @e, p.entity_id, 4 FROM catalog_product_entity p WHERE @ok AND TRIM(p.sku) IN ('TGS-2024042309', 'TGS-2023041081', 'C695', 'C989', 'C427');
INSERT IGNORE INTO catalog_product_link_attribute_int (product_link_attribute_id, link_id, value)
SELECT a.product_link_attribute_id, l.link_id, FIELD(TRIM(p.sku), 'TGS-2024042309', 'TGS-2023041081', 'C695', 'C989', 'C427')
  FROM catalog_product_link l
  JOIN catalog_product_entity p ON p.entity_id = l.linked_product_id
  JOIN catalog_product_link_attribute a ON a.link_type_id = 4 AND a.product_link_attribute_code = 'position'
 WHERE @ok AND l.product_id = @e AND l.link_type_id = 4;

-- 8. Search redirects for the course code
UPDATE catalogsearch_query SET redirect = 'https://www.tertiarycourses.com.sg/develop-agentic-ai-workflows-with-openai-agent-sdk.html'
 WHERE @ok AND query_text IN ('c434', 'c0434');

-- 9. Funding Options card -> the WSQ twin (content-only UPDATE; never a model save)
UPDATE cms_block SET content = '<h2>Funding and Grant Applications</h2>\n<p>No funding is available for this course</p>\n<p>For WSQ funding, please checkout the details at&nbsp;<span style="text-decoration: underline;"><a href="https://www.tertiarycourses.com.sg/wsq-develop-ai-agents-with-openai-agent-development-kit.html" title="WSQ - Develop AI Agents with OpenAI Agent Development Kit">WSQ - Develop AI Agents with OpenAI Agent Development Kit</a></span></p>', update_time = NOW()
 WHERE @ok AND identifier = 'course_C434_funding_and_grant' AND content <> '<h2>Funding and Grant Applications</h2>\n<p>No funding is available for this course</p>\n<p>For WSQ funding, please checkout the details at&nbsp;<span style="text-decoration: underline;"><a href="https://www.tertiarycourses.com.sg/wsq-develop-ai-agents-with-openai-agent-development-kit.html" title="WSQ - Develop AI Agents with OpenAI Agent Development Kit">WSQ - Develop AI Agents with OpenAI Agent Development Kit</a></span></p>';
