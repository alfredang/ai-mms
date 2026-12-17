-- 2007: TGS-2021008700 "WSQ - AI Vibe Coding for Excel VBA"
--       -> "WSQ - Build Interactive Excel Dashboard with Microsoft Copilot" (owner request, 17 Dec 2026)
--
-- REPURPOSE in place (entity 1219). SKU unchanged, stays WSQ: funding tags, price, duration, schedule
-- options and the funding / skills-framework / brochure cms_blocks are left alone. TSC unchanged
-- (Software Design ICT-DES-3005-1.1). PROBED on SG prod before writing:
--   * the supplied LO1-LO5 equal the live learning_outcomes block (case only) -> block NOT touched;
--   * validity 27-09-2021 - 26-09-2027 already equals news_from_date / news_to_date -> NOT touched.
-- What changes:
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--     (rendered with the course's own 6 badges: WSQ, SFC, PSEA, SFEC, Absentee Payroll, MCES)
--   * short_description (owner's About), description (5 topics + LSN_DATA marker; the VBA sub-topics,
--     31 labs and quizzes 286-290 leave the lesson, their mmd_lesson_quiz rows are kept)
--   * prerequisite Software list: "any generative AI assistant" -> Microsoft Copilot
--   * trainerprofile: Dr. Alfred Ang rewritten to the trainer-profile rule; the other four trainers'
--     course paragraph rewritten, career paragraph kept byte-for-byte (their shared profiles render)
--   * categories (owner: "place under Microsoft Copilot Series catalog page"): IN to 357 Microsoft
--     Copilot Series after the last funded course, above the C- block. Every current category is kept
--     (Excel, VBA, Microsoft, Microsoft 365, Programming, RPA, WSQ groupings): the course still teaches
--     Excel VBA.
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy 301s
--     flattened to one hop. C357's own ai-vibe-coding-for-excel-vba paths are never matched (the
--     patterns are anchored on the 'wsq-' slug).
--   * search redirects: rows on the old URL -> the new URL, except the old title -> AI Vibe Coding Series
--     category and the C357 code search c0357 -> C357; new-title terms added.
--
-- Not touched: whoshouldattend (analyst / report roles fit), up-sells, reviews, courseware + brochure.
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2021008700' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'wsq-ai-vibe-coding-for-excel-vba.html';
SET @new_slug := 'wsq-build-interactive-excel-dashboard-with-microsoft-copilot';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Build Interactive Excel Dashboard with Microsoft Copilot';
SET @new_name  := CONCAT('WSQ - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% WSQ Build Interactive Excel Dashboard with Microsoft Copilot | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Build interactive Excel dashboards with Microsoft Copilot: PivotTables, slicers, KPIs and VBA automation. Up to 70% WSQ funding; SkillsFuture Credit claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2021008700-20261217-052451.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et AND backend_type='text');
SET @a_sd   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_desc := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='description'       AND entity_type_id=@et);
SET @a_pre  := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='prerequisite'      AND entity_type_id=@et);
SET @a_tp   := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text SET value = 'Excel dashboard course, Excel dashboard training Singapore, interactive Excel dashboard, Microsoft Copilot in Excel, PivotTables and PivotCharts, Excel VBA automation, WSQ Excel dashboard course, SkillsFuture Credit course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong>Build Interactive Excel Dashboard with Microsoft Copilot</strong> is designed to equip learners with practical skills to create dynamic, interactive, and automated dashboards using Microsoft Excel, Microsoft Copilot, and Visual Basic for Applications (VBA).</p>
<p>Learners will explore how to leverage Microsoft Copilot to analyse data, generate Excel formulas, identify trends, and create meaningful data visualisations. The course covers essential dashboard development techniques, including PivotTables, PivotCharts, slicers, interactive charts, and Key Performance Indicators (KPIs) to transform raw data into actionable business insights.</p>
<p>Through hands-on exercises, participants will learn to use Microsoft Copilot to generate, explain, debug, and optimise VBA code for automating repetitive tasks, enhancing dashboard interactivity, and streamlining data processing workflows. Learners will also explore how to integrate VBA macros with Excel dashboard components to develop customised reporting solutions.</p>
<p>By the end of the course, participants will be able to design and build professional interactive Excel dashboards, automate reporting processes using AI-assisted VBA programming, and leverage Microsoft Copilot to improve data analysis, visualisation, and business decision-making.</p>
<p>See more <a href="/microsoft-copilot-series.html">Microsoft Copilot courses</a> and <a href="/microsoft-excel-trainings.html">Microsoft Excel training</a> in Singapore.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

-- LSN_DATA marker (admin Lesson editor) + the HTML the storefront renders, same five topics.
UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1: AI-Assisted Excel Dashboard and Interface Design Using Microsoft Copilot and VBA","subsecs":[]},{"title":"Topic 2: VBA Programming Fundamentals and Macro Automation with Microsoft Copilot","subsecs":[]},{"title":"Topic 3: Creating Custom VBA Functions and Automated Dashboard Features","subsecs":[]},{"title":"Topic 4: Managing Excel Objects, Interactive Charts, and VBA Debugging with Microsoft Copilot","subsecs":[]},{"title":"Topic 5: Developing Interactive UserForms, Dashboard Controls, and Documentation using VBA","subsecs":[]}] -->
<p><strong>Topic 1: AI-Assisted Excel Dashboard and Interface Design Using Microsoft Copilot and VBA</strong></p>
<p><strong>Topic 2: VBA Programming Fundamentals and Macro Automation with Microsoft Copilot</strong></p>
<p><strong>Topic 3: Creating Custom VBA Functions and Automated Dashboard Features</strong></p>
<p><strong>Topic 4: Managing Excel Objects, Interactive Charts, and VBA Debugging with Microsoft Copilot</strong></p>
<p><strong>Topic 5: Developing Interactive UserForms, Dashboard Controls, and Documentation using VBA</strong></p>
'
 WHERE attribute_id = @a_desc AND entity_id = @e AND @ok;

-- Only the AI-assistant <li>; the rest of the blob is house entry-requirement and funding copy.
UPDATE catalog_product_entity_text
   SET value = REPLACE(value, '<li>A free account on a generative AI assistant of your choice, e.g. <a href="https://chatgpt.com/" target="_blank">ChatGPT</a>, <a href="https://gemini.google.com/" target="_blank">Google Gemini</a> or <a href="https://copilot.microsoft.com/" target="_blank">Microsoft Copilot</a> (the free tier is sufficient)</li>', '<li><a href="https://www.microsoft.com/en-sg/microsoft-365/copilot" target="_blank">Microsoft Copilot</a> &ndash; Copilot in Excel needs a Microsoft 365 plan that includes Copilot; the free <a href="https://copilot.microsoft.com/" target="_blank">Copilot app</a> is enough for generating and explaining VBA code</li>')
 WHERE attribute_id = @a_pre AND entity_id = @e AND @ok
   AND value NOT LIKE '%microsoft-365/copilot%';

UPDATE catalog_product_entity_text SET value = '<p><strong>Jim Gan Chiu Liang:&nbsp;</strong>Jim Gan Chiu Liang is an experienced software developer and data automation specialist with over 15 years of experience in designing and implementing Microsoft Excel VBA solutions for business process optimization. His expertise lies in developing automated workflows, interactive dashboards, and complex financial models that reduce manual workload and improve data accuracy. Jim has worked with organizations across finance, logistics, and education sectors, helping them leverage Excel&rsquo;s advanced programming capabilities to drive efficiency and decision-making.</p>
<p>In &ldquo;Build Interactive Excel Dashboard with Microsoft Copilot,&rdquo; Jim draws on his work building interactive dashboards and automated workflows in Excel. He guides participants through using Microsoft Copilot to analyse data and generate formulas, building PivotTables, PivotCharts, slicers and KPI charts, and writing VBA with Copilot to refresh and format reports automatically. Through hands-on exercises with real-world case studies, learners finish with a working interactive dashboard and the macros that keep it up to date.</p>
<p><strong></strong></p>
<p><strong>Terence Ee:&nbsp;</strong>Terence Ee is a data analytics and business automation consultant with over two decades of experience in digital transformation and corporate training. Specializing in Excel VBA, Power Query, and process improvement, he has led multiple automation projects that streamlined operations for multinational companies and SMEs. His strong background in statistics and data modeling allows him to bridge analytical problem-solving with technical implementation effectively.</p>
<p>In &ldquo;Build Interactive Excel Dashboard with Microsoft Copilot,&rdquo; Terence helps participants turn reporting data into interactive dashboards with Microsoft Copilot and Excel VBA. His sessions cover using Copilot to analyse trends and generate formulas, building PivotTables, slicers and interactive charts, and automating report refreshes with VBA, including error handling and user-defined functions. With his pragmatic and interactive teaching style, he ensures learners can build and maintain dashboards for their own workplace data.</p>
<p><strong></strong></p>
<p><strong>Liew Sing Loon (Sen Ru):&nbsp;</strong>Liew Sing Loon (Sen Ru) is an IT systems specialist and data analytics educator with extensive experience in software automation and database integration. With a strong background in programming and information management, he has trained professionals in applying Excel VBA and SQL to solve complex business challenges. His expertise in workflow design and automation enables organizations to modernize their reporting systems and streamline data processing.</p>
<p>In &ldquo;Build Interactive Excel Dashboard with Microsoft Copilot,&rdquo; Sing Loon focuses on structured dashboard design and AI-assisted VBA development. His sessions cover planning a dashboard layout and its KPIs, using Microsoft Copilot to generate and debug VBA, building UserForms and dashboard controls, and documenting the finished workbook. Through structured exercises and case-based learning, he equips learners to build, test and maintain interactive Excel dashboards that improve reporting accuracy.</p>
<p><strong></strong></p>
<p><strong>Dwight Nuwan Fonseka:&nbsp;</strong>Dwight Nuwan Fonseka is a data engineer and analytics professional with extensive experience in workflow automation, business intelligence, and software development. Over his career, he has delivered automation and data management solutions using Excel VBA, Python, and SQL across sectors such as finance, logistics, and education. Known for his ability to simplify complex technical topics, Dwight has trained professionals in building scalable data systems and automated reporting frameworks.</p>
<p>In &ldquo;Build Interactive Excel Dashboard with Microsoft Copilot,&rdquo; Dwight guides participants through the full process of turning raw data into an interactive dashboard. His sessions cover using Microsoft Copilot to clean and analyse data, building PivotTables, PivotCharts and slicers, and integrating VBA macros with dashboard components to automate reporting. Through his methodical, example-driven approach, learners gain the skills to deliver dashboards that support business decisions.</p>
<p><strong></strong></p>
<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang builds data tools with AI assistants every day, and Excel workbooks are where much of that work starts: business users hand him a spreadsheet and ask for a dashboard. Among the more than 300 public repositories on his GitHub, several turn Excel data into interactive dashboards of the kind this course builds. novapivot is a pivot table and chart analytics dashboard with a drag-and-drop builder and six chart types; financialtrend takes an uploaded Excel file and returns growth metrics, trend charts, forecasts and best, base and worst scenario modelling; itsupportreport turns an IT support ticket Excel file into a weekly report with a dashboard, KPIs and embedded charts; novafinancialratiocalculator calculates 15 financial ratios across profitability, liquidity, efficiency, debt and market categories; and kacificlogistics is a filterable inventory dashboard that derives stock status from a CSV file. He built these with AI assistants, the same method this course applies to Microsoft Copilot in Excel and to Excel VBA. He is Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd and the founder of Tertiary Courses, and holds a PhD in Electrical Engineering from NUS, an MSc in Electrical and Electronic Engineering from NTU and a B.Sc (Hons) in Physics from NUS. He is a Claude Certified Architect and a Claude Certified Associate, and a Microsoft Certified AI Engineer Associate (AI-102).</p>

<p>In this course, Dr. Ang shows learners how to build an interactive Excel dashboard with Microsoft Copilot, from raw data to a report that managers can filter themselves. Topic 1 covers AI-assisted Excel dashboard and interface design, using Microsoft Copilot to analyse the data, suggest formulas and pick the KPIs and charts that fit the question. Topic 2 covers VBA programming fundamentals and macro automation, with Copilot generating and explaining the VBA code. Topic 3 covers creating custom VBA functions and automated dashboard features that refresh and format a report in one click. Topic 4 covers managing Excel objects, PivotTables, PivotCharts, slicers and interactive charts, and debugging VBA with Copilot when the code does not do what was asked. Topic 5 covers interactive UserForms, dashboard controls and the documentation a colleague needs to maintain the workbook. Because his own dashboards started as plain spreadsheets, he can show learners how to describe a dashboard to Copilot clearly, check the formula or macro that comes back, and test it on a copy of the data before it reaches a live report. As an ACTA-certified trainer and DACE-certified curriculum developer, he runs this Excel dashboard training in Singapore as guided practice on business data, and each learner leaves with a working Excel VBA dashboard they built and documented. To see the tools he builds, explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>
'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok;

-- ---------------------------------------------------------------- categories
DROP TEMPORARY TABLE IF EXISTS tmp_1219_old;
CREATE TEMPORARY TABLE tmp_1219_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1219_old
SELECT store_id, request_path FROM core_url_rewrite
 WHERE product_id = @e AND is_system = 1 AND @ok
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- New membership: slot = after the last TGS- course. Base table and storefront index are numbered
-- separately, so each gets its own slot. Rows from the slot down move one place.
DROP TEMPORARY TABLE IF EXISTS tmp_1219_cat;
CREATE TEMPORARY TABLE tmp_1219_cat (category_id INT PRIMARY KEY, ukey VARCHAR(120), pos_b INT, pos_i INT);
INSERT INTO tmp_1219_cat (category_id, ukey, pos_b, pos_i)
SELECT c.id, c.ukey,
       (SELECT IFNULL(MAX(cp.position), 0) + 1 FROM catalog_category_product cp
          JOIN catalog_product_entity p ON p.entity_id = cp.product_id
         WHERE cp.category_id = c.id AND p.sku LIKE 'TGS-%'),
       (SELECT IFNULL(MAX(ci.position), 0) + 1 FROM catalog_category_product_index ci
          JOIN catalog_product_entity p ON p.entity_id = ci.product_id
         WHERE ci.category_id = c.id AND ci.store_id = @sid AND p.sku LIKE 'TGS-%')
  FROM (SELECT 357 AS id, 'microsoft-copilot-series' AS ukey) c
  JOIN catalog_category_entity ce ON ce.entity_id = c.id
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM catalog_category_product x WHERE x.category_id = c.id AND x.product_id = @e);

UPDATE catalog_category_product cp JOIN tmp_1219_cat t ON t.category_id = cp.category_id
   SET cp.position = cp.position + 1 WHERE cp.position >= t.pos_b;
UPDATE catalog_category_product_index ci JOIN tmp_1219_cat t ON t.category_id = ci.category_id
   SET ci.position = ci.position + 1 WHERE ci.store_id = @sid AND ci.position >= t.pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT category_id, @e, pos_b FROM tmp_1219_cat;
INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT category_id, @e, pos_i, 1, @sid, 4 FROM tmp_1219_cat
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

-- Every old system path 301s to the new bare slug.
INSERT IGNORE INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options, description)
SELECT o.store_id, CONCAT('manual-301-', MD5(o.request_path), '-', o.store_id), o.request_path, @new, 0, 'RP',
       'TGS-2021008700 repurposed: AI Vibe Coding for Excel VBA -> Build Interactive Excel Dashboard with Microsoft Copilot'
  FROM tmp_1219_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1219_old;

-- Product-in-category system row for the new category (flat category URLs).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system)
SELECT @sid, t.category_id, @e, CONCAT('product/', @e, '/', t.category_id), CONCAT(t.ukey, '/', @new),
       CONCAT('catalog/product/view/id/', @e, '/category/', t.category_id), 1
  FROM tmp_1219_cat t;
DROP TEMPORARY TABLE IF EXISTS tmp_1219_cat;

-- ---------------------------------------------------------------- search redirects
-- Old title -> the AI Vibe Coding Series category (SG: funded course or category, never a C- course).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'ai-vibe-coding-series.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('ai vibe coding for excel vba', 'wsq - ai vibe coding for excel vba');

-- C357's own course-code search opens C357 (the one allowed C- target on SG).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, 'ai-vibe-coding-for-excel-vba.html')
 WHERE redirect = CONCAT(@site, @old) AND @ok
   AND LOWER(TRIM(query_text)) IN ('c357', 'c0357');

-- Excel VBA / Excel + AI terms stay on this course (it still teaches Excel VBA).
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Build Interactive Excel Dashboard with Microsoft Copilot' AS q
        UNION ALL SELECT 'WSQ - Build Interactive Excel Dashboard with Microsoft Copilot'
        UNION ALL SELECT 'Excel dashboard with Copilot'
        UNION ALL SELECT 'Copilot Excel dashboard') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
