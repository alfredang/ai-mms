-- 2058: TGS-2026064176 "CASL - AI Agent with Hermes Agent"
--       -> "CASL - Build Agentic AI and NLP Applications with Langflow" (owner request, 2 Jan 2027)
--
-- Back to the title SkillsFuture and the LMS have always held for this code (course type CASL). Undoes the
-- Hermes rename of migrations 675 / 1084. Converted in place (entity 1115 on SG), same pattern as 2009.
-- PROBED on SG prod before writing:
--   * funding validity 15-08-2026 - 14-08-2027 already equals news_from_date / news_to_date and
--     mmd_course_availability -> NOT touched; price, schedule options, categories, badges, CASL Skills unchanged.
--   * there was no learning_outcomes block under this SKU -> inserted.
-- What changes: name, slug, SEO meta, image labels, cover, About, Lesson + outline, learning outcomes, job roles,
--   software list, trainer profiles, URL rewrites (every old path 301s in one hop), search redirects.
-- Hermes intent: "hermes" search terms and the links in blog post 259 go to the AI Agents Series category;
--   the C1871 funding block no longer sends Hermes learners to this course.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026064176' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'casl-ai-agent-with-hermes-agent.html';
SET @new_slug := 'casl-build-agentic-ai-and-nlp-applications-with-langflow';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Build Agentic AI and NLP Applications with Langflow';
SET @new_name  := CONCAT('CASL - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% CASL Build Agentic AI and NLP Applications with Langflow | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build agentic AI and NLP applications with Langflow: RAG, AI agents, Streamlit, MCP. Up to 70% CASL funding; SkillsFuture Credit and UTAP claimable.'
         WHEN 'course_image_url' THEN 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2026064176-20270102-002711.png'
         ELSE @new_title END
 WHERE v.entity_id = @e AND @ok
   AND a.attribute_code IN ('name','url_key','url_path','meta_title','meta_description','course_image_url',
                            'image_label','small_image_label','thumbnail_label');

UPDATE catalog_product_entity_media_gallery_value g
  JOIN catalog_product_entity_media_gallery m ON m.value_id = g.value_id
   SET g.label = @new_title
 WHERE m.entity_id = @e AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et);
SET @a_sd := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_ds := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='description'       AND entity_type_id=@et);
SET @a_wa := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='whoshouldattend'   AND entity_type_id=@et);
SET @a_pr := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='prerequisite'      AND entity_type_id=@et);
SET @a_tp := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text SET value = 'Langflow course, Langflow training Singapore, agentic AI course, NLP course, RAG with Langflow, Streamlit chatbot, Model Context Protocol (MCP), CASL agentic AI course, SkillsFuture Credit course, UTAP claimable course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong>Build Agentic AI and NLP Applications with Langflow</strong> equips learners with essential skills in Natural Language Processing (NLP) and agentic AI development. Participants will gain hands-on experience in performing text representation using word embeddings, language modeling, and machine learning-based text classification. The course also covers strategic methods to enhance memory networks in AI agents, providing a strong foundation in building intelligent, language-based systems.</p>
<p>Through step-by-step guidance on using Langflow, learners will explore how to build and deploy LLM-powered chatbots, Retrieval-Augmented Generation (RAG) systems, and multi-agent workflows. The course also introduces Streamlit for developing custom AI interfaces and MCP for scalable agent communication. This training is ideal for professionals looking to deepen their technical skills and apply AI in real-world use cases.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/ai-agents-series.html">AI agents training</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1 Introduction to Agentic AI and Langflow","subsecs":[{"title":"Overview of Agentic AI and LLM","links":[]},{"title":"Use Cases of Agentic AI and LLM","links":[]},{"title":"Build and Deploy Your No-Code LLM-Powered Chatbot","links":[]},{"title":"Installation of Langflow","links":[]},{"title":"Explore Langflow Interface","links":[]},{"title":"Build and Deploy a Simple Agentic AI Flow with Langflow","links":[]}]},{"title":"Topic 2 Build a RAG with Langflow","subsecs":[{"title":"Overview of Tokenization, Embedding and Vector Store","links":[]},{"title":"Introduction to Retrieval Augmented Generation (RAG)","links":[]},{"title":"Chunking Strategies","links":[]},{"title":"Best Practices of Using RAG","links":[]},{"title":"Build a RAG workflow with Langflow","links":[]}]},{"title":"Topic 3 Build an AI Agent with Langflow","subsecs":[{"title":"Overview of AI agent fundamentals - tools, memories and LLM","links":[]},{"title":"Reasoning framework for AI agents","links":[]},{"title":"Build a sequential task multi agent workflow on Langflow","links":[]},{"title":"Build a travel planning agent workflow on Langflow","links":[]}]},{"title":"Topic 4 Build a Streamlit AI Chatbot App","subsecs":[{"title":"Streamlit fundamentals","links":[]},{"title":"Create an LLM chatbot with Streamlit","links":[]},{"title":"Create and deploy a text classifier with Streamlit","links":[]}]},{"title":"Topic 5 Model Context Protocol (MCP)","subsecs":[{"title":"Overview of Model Context Protocol MCP","links":[]},{"title":"Create MCP Client and Server with Langflow","links":[]},{"title":"Deploy a Langflow MCP server","links":[]}]}] -->
<p><strong>Topic 1 Introduction to Agentic AI and Langflow</strong></p>
<p><em>Overview of Agentic AI and LLM</em></p>
<p><em>Use Cases of Agentic AI and LLM</em></p>
<p><em>Build and Deploy Your No-Code LLM-Powered Chatbot</em></p>
<p><em>Installation of Langflow</em></p>
<p><em>Explore Langflow Interface</em></p>
<p><em>Build and Deploy a Simple Agentic AI Flow with Langflow</em></p>
<p><strong>Topic 2 Build a RAG with Langflow</strong></p>
<p><em>Overview of Tokenization, Embedding and Vector Store</em></p>
<p><em>Introduction to Retrieval Augmented Generation (RAG)</em></p>
<p><em>Chunking Strategies</em></p>
<p><em>Best Practices of Using RAG</em></p>
<p><em>Build a RAG workflow with Langflow</em></p>
<p><strong>Topic 3 Build an AI Agent with Langflow</strong></p>
<p><em>Overview of AI agent fundamentals - tools, memories and LLM</em></p>
<p><em>Reasoning framework for AI agents</em></p>
<p><em>Build a sequential task multi agent workflow on Langflow</em></p>
<p><em>Build a travel planning agent workflow on Langflow</em></p>
<p><strong>Topic 4 Build a Streamlit AI Chatbot App</strong></p>
<p><em>Streamlit fundamentals</em></p>
<p><em>Create an LLM chatbot with Streamlit</em></p>
<p><em>Create and deploy a text classifier with Streamlit</em></p>
<p><strong>Topic 5 Model Context Protocol (MCP)</strong></p>
<p><em>Overview of Model Context Protocol MCP</em></p>
<p><em>Create MCP Client and Server with Langflow</em></p>
<p><em>Deploy a Langflow MCP server</em></p>
'
 WHERE attribute_id = @a_ds AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<ul><li>NLP Engineer</li><li>AI Engineer</li><li>AI Agent Developer</li><li>Machine Learning Engineer</li><li>Data Scientist</li><li>Data Analyst (text analytics)</li><li>Chatbot Developer</li><li>Conversational AI Designer</li><li>RAG and Knowledge Systems Engineer</li><li>AI Solutions Architect</li><li>Automation Engineer</li><li>Workflow Automation Specialist</li><li>Prompt Engineer</li><li>Software Developer (AI integration)</li><li>Business Process Automation Analyst</li></ul>'
 WHERE attribute_id = @a_wa AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = REPLACE(value, '<li><a href="https://hermes-agent.nousresearch.com/" target="_blank">Hermes Agent desktop app</a> – free</li>', '<li><a href="https://www.langflow.org/" target="_blank">Langflow</a> – free</li><li><a href="https://www.python.org/downloads/" target="_blank">Python</a> (for Langflow and Streamlit) – free</li><li><a href="https://code.visualstudio.com/" target="_blank">Visual Studio Code</a> – free</li>')
 WHERE attribute_id = @a_pr AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong data-course-bio>Mohan Pothula:</strong> Mohan Pothula is a Certified Kubernetes Administrator (CKA) and enterprise architect with more than 20 years of experience designing secure, cloud-native platforms for financial, media and telecommunications organisations. He has held senior architecture roles at DBS Bank, SPH Media and Mediacorp, leading cloud migration, data platform modernisation and AI/ML enablement on AWS, Azure and Kubernetes. His DevOps expertise includes Docker, Jenkins, CI/CD pipelines, infrastructure as code and microservices, and he is experienced in operationalising AI models within cloud environments. He also holds certifications in AWS Solutions Architecture and Cloudera Administration, and he is known for architectures that satisfy stringent security and regulatory requirements. His work has included data governance, real-time analytics and API-driven architectures, which gives him a clear view of how agentic AI and NLP applications connect to enterprise data and systems.</p>

<p>In this course, Build Agentic AI and NLP Applications with Langflow, Mohan connects each Langflow workflow with the engineering needed to run it reliably. Topic 1 introduces agentic AI, large language models and the Langflow interface, and learners build and deploy a no-code LLM chatbot. Topic 2 covers tokenization, word embedding, vector stores and chunking strategies, then builds a retrieval augmented generation (RAG) workflow with Langflow. Topic 3 looks at tools, memory and reasoning frameworks for AI agents, and learners build a sequential multi-agent workflow and a travel planning agent. Topic 4 builds a Streamlit chatbot and a text classifier, and Topic 5 covers the Model Context Protocol (MCP), from creating an MCP client and server to deploying a Langflow MCP server. Mohan draws on his work with containers, Kubernetes and cloud platforms to explain how a Langflow flow, a Streamlit app or an MCP server can be packaged, hosted and monitored, how API keys are protected, and how access to enterprise data is kept within agreed limits. Participants leave able to build agentic AI applications and to plan their operation with the discipline expected in enterprise environments.</p>
<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang builds agentic AI and NLP applications as part of his daily work, and his public GitHub portfolio of more than 300 repositories covers every part of this course. His Langflow-and-Streamlit-Tutorial repository holds the Python examples he uses to teach Streamlit, including an LLM chatbot and a text classifier. text-classifer-rag-multi-agents is a retrieval augmented generation (RAG) chatbot that classifies each customer query and routes it to a specialised agent, with document embeddings kept in a ChromaDB vector store. trip-advisor is a Streamlit app in which planner, budget, local guide and research agents work together on a travel plan, and strong-password-generator-mcp is a Model Context Protocol (MCP) server. As Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd, he leads agentic AI adoption across customer service, internal workflows and analytics, working with Langflow, n8n, Flowise, OpenAI Agents SDK, Claude Agent SDK, Microsoft AutoGen and CrewAI. He earned a PhD in Electrical Engineering from NUS and is a Claude Certified Architect and a Claude Certified Associate, a Microsoft Certified AI Engineer Associate (AI-102), and an IBM certified instructor for the AI Practitioners course.</p>

<p>In this course, Build Agentic AI and NLP Applications with Langflow, Dr. Ang takes learners from a first flow to a deployed agent. Topic 1 introduces agentic AI, large language models and the Langflow interface, and learners build and deploy a no-code LLM chatbot. Topic 2 explains tokenization, word embedding, vector stores and chunking strategies, then builds a RAG workflow with Langflow. Topic 3 covers the tools, memory and reasoning frameworks behind AI agents, with a sequential multi-agent workflow and a travel planning agent built in Langflow. Topic 4 moves to code with a Streamlit chatbot and a text classifier, and Topic 5 covers the Model Context Protocol (MCP), from creating an MCP client and server to deploying a Langflow MCP server. Because he has built a working version of each of these, he can show learners in Singapore where projects usually go wrong: poor chunking, weak retrieval, memory that grows without limit, and tools with too much access. As an ACTA-certified trainer he keeps the sessions practical, with learners building and testing their own flows throughout. See his projects at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>
<p><strong data-course-bio>Tan Woei Ming:</strong> Tan Woei Ming is a data scientist and AI engineer with over 15 years of experience in machine learning, computer vision and intelligent automation. He has led projects involving predictive analytics, deep learning and AI-driven process optimisation within the semiconductor and manufacturing sectors, translating complex AI technologies into practical business applications. His expertise spans Python, PyTorch, TensorFlow and Langflow, and he integrates natural language processing (NLP) models with real-time applications to support decision-making and automation. He holds a Master&#x27;s in Intelligent Systems from the National University of Singapore (NUS) and a First-Class Honours in Electrical and Electronic Engineering from NTU.</p>

<p>In this course, Build Agentic AI and NLP Applications with Langflow, Woei Ming teaches participants to design and deploy modular AI pipelines, with the language processing behind them explained in plain terms. Topic 1 introduces agentic AI, large language models and the Langflow interface, and learners build and deploy a no-code LLM chatbot. Topic 2 covers tokenization, word embedding and vector stores, compares chunking strategies, and builds a retrieval augmented generation (RAG) workflow with Langflow. Topic 3 looks at how AI agents use tools, memory and reasoning frameworks, with a sequential multi-agent workflow and a travel planning agent as the builds. Topic 4 uses Streamlit to create an LLM chatbot and to create and deploy a text classifier, where his machine learning background helps learners judge how well a classifier performs. Topic 5 covers the Model Context Protocol (MCP), with learners creating an MCP client and server and deploying a Langflow MCP server. By combining theory with hands-on projects, he helps learners bring agentic AI and NLP applications into real business use, with the testing and safeguards needed to run them responsibly.</p>
<p><strong data-course-bio>Dwight Nuwan Fonseka:</strong> Dwight Nuwan Fonseka is an ACLP-certified trainer and Head of Data Science at Plano Pte. Ltd., with deep expertise in machine learning, data analytics and AI applications. His hands-on work includes developing predictive models and deep learning solutions in Python and R using TensorFlow and Keras, as well as RShiny dashboards. He brings a professional background in healthcare, finance and customer analytics, and an applied approach to AI that attends to both its opportunities and its risks. Dwight also holds a Masters in Education from NTU and has eight years of teaching experience in Singapore and overseas.</p>

<p>In this course, Build Agentic AI and NLP Applications with Langflow, Dwight uses his machine learning and programming background to explain what happens inside each Langflow component. Topic 1 introduces agentic AI, large language models and the Langflow interface, and learners build and deploy a no-code LLM chatbot. Topic 2 covers tokenization, word embedding and vector stores, then chunking strategies and a retrieval augmented generation (RAG) workflow with Langflow. Topic 3 explains tools, memory and reasoning frameworks for AI agents, and learners build a sequential multi-agent workflow and a travel planning agent. Topic 4 covers Streamlit fundamentals, an LLM chatbot and a text classifier that learners create and deploy; his experience of building predictive models and dashboards is especially useful here. Topic 5 covers the Model Context Protocol (MCP), from creating an MCP client and server to deploying a Langflow MCP server. Throughout, he asks learners to check what their applications produce and to consider where an AI answer could be wrong or misused. Learners leave with hands-on experience of building agentic AI and NLP applications that support business work in a controlled, responsible way.</p>
<p><strong data-course-bio>Teh Siew Yee:</strong> Teh Siew Yee is a digital transformation and analytics leader with more than two decades of experience in data science, artificial intelligence and enterprise technology solutions. Having held senior roles at Standard Chartered, TikTok and Hewlett-Packard, Siew Yee brings deep expertise in AI governance, business intelligence and cloud-based analytics. Siew Yee holds a Master of IT in Business (Artificial Intelligence) from Singapore Management University and is an ACLP-certified trainer whose sessions combine case studies, role-plays and reflective exercises to make complex concepts practical.</p>

<p>In this course, Build Agentic AI and NLP Applications with Langflow, Siew Yee focuses on connecting AI theory with business problem-solving. Topic 1 introduces agentic AI, large language models and their use cases, and learners explore the Langflow interface, then build and deploy a no-code LLM chatbot. Topic 2 covers tokenization, word embedding and vector stores, followed by chunking strategies, best practices for retrieval augmented generation (RAG) and a RAG workflow with Langflow. Topic 3 covers the tools, memory and reasoning frameworks that AI agents rely on, and learners build a sequential multi-agent workflow and a travel planning agent. Topic 4 builds an LLM chatbot and a text classifier with Streamlit, so that colleagues can use the result in a web browser. Topic 5 covers the Model Context Protocol (MCP), with learners creating an MCP client and server and deploying a Langflow MCP server. Drawing on experience in AI governance and enterprise analytics, Siew Yee guides learners to decide which data an agent may use, who reviews its output and how its value is measured, so that the applications built in class can be taken back to the workplace with clear limits and a clear purpose.</p>'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok
   AND LOCATE('Hermes Agent', value) > 0;

-- ---------------------------------------------------------------- learning outcomes block
SET @lo := 'course_TGS-2026064176_learning_outcomes';
INSERT INTO cms_block (title, identifier, content, creation_time, update_time, is_active)
SELECT 'Course TGS-2026064176 - Learning Outcomes', @lo, '', NOW(), NOW(), 1 FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM (SELECT identifier FROM cms_block) b WHERE b.identifier = @lo);
INSERT IGNORE INTO cms_block_store (block_id, store_id)
SELECT block_id, 0 FROM cms_block WHERE identifier = @lo AND @ok;
UPDATE cms_block SET content = '<p>By end of the course, learners should be able to:</p>
<ul>
<li>LO1: Identify the tasks associated with natural language processing (NLP).</li>
<li>LO2: Perform text representation using word embedding.</li>
<li>LO3: Perform language processing and modeling.</li>
<li>LO4: Build text classification using machine learning.</li>
<li>LO5: Determine strategies to enhance memory networks.</li>
</ul>', update_time = NOW()
 WHERE identifier = @lo AND @ok;

-- C1871 "AI Agent with Hermes Agent" has no funded twin any more.
UPDATE cms_block SET content = '<p>No funding is available for this course</p>', update_time = NOW()
 WHERE identifier = 'course_C1871_funding_and_grant' AND @ok
   AND LOCATE('casl-ai-agent-with-hermes-agent', content) > 0;

-- ---------------------------------------------------------------- blog post 259 (Hermes Enterprise AI Agents)
SET @has_blog := (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mmd_blog_post');
SET @sql := IF(@ok AND @has_blog > 0,
  'UPDATE mmd_blog_post SET content = REPLACE(REPLACE(REPLACE(content,
     ''The <a href="https://www.tertiarycourses.com.sg/index.php/casl-ai-agent-with-hermes-agent.html" rel="follow">register for the WSQ AI Agent with Hermes Agent course</a> pathway offers'',
     ''Our <a href="https://www.tertiarycourses.com.sg/ai-agents-series.html" rel="follow">AI agents courses in Singapore</a> offer''),
     ''<strong>sign up for the WSQ AI Agent with Hermes Agent course</strong>'', ''<strong>see our AI agents courses in Singapore</strong>''),
     ''https://www.tertiarycourses.com.sg/index.php/casl-ai-agent-with-hermes-agent.html'', ''https://www.tertiarycourses.com.sg/ai-agents-series.html'')
   WHERE content LIKE ''%casl-ai-agent-with-hermes-agent.html%''',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_2058_old;
CREATE TEMPORARY TABLE tmp_2058_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_2058_old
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
       'TGS-2026064176 converted: AI Agent with Hermes Agent -> Build Agentic AI and NLP Applications with Langflow'
  FROM tmp_2058_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_2058_old;

-- ---------------------------------------------------------------- search redirects
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'ai-agents-series.html')
 WHERE redirect = CONCAT(@site, @old) AND LOWER(query_text) LIKE '%hermes%' AND @ok;
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE LOWER(query_text) LIKE '%langflow%' AND store_id = @sid AND @ok
   AND redirect IN (CONCAT(@site, 'agentic-ai-series.html'), CONCAT(@site, 'ai-applications-series.html'));

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'CASL - Build Agentic AI and NLP Applications with Langflow' AS q
        UNION ALL SELECT 'CASL Build Agentic AI and NLP Applications with Langflow'
        UNION ALL SELECT 'langflow course'
        UNION ALL SELECT 'nlp course') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
