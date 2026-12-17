-- 2009: TGS-2026066894 "CASL - AI Vibe Coding for iOS and Android Apps"
--       -> "CASL - Mobile Apps Development with AI" (owner request, 17 Dec 2026)
--
-- Converted in place (entity 1310 on SG). SKU unchanged, stays CASL: funding tags, price, duration,
-- schedule options, categories, prerequisite, whoshouldattend and the certification / casl_skills
-- cms_blocks are left alone. PROBED on SG prod before writing:
--   * validity 19-10-2026 - 18-10-2028 already equals news_from_date / news_to_date -> NOT touched;
--   * the supplied LO1-LO6 differ from the live block -> learning_outcomes block replaced;
--   * the outline (6 topics, no quizzes, no links) was derived from the OLD LOs -> rebuilt as one
--     topic per new LO, LSN_DATA and the public outline together.
-- What changes:
--   * name, url_key / url_path, meta_title (full rendered shape, seo-meta.md), meta_description,
--     meta_keyword, cover alt labels + media-gallery label, course_image_url -> new R2 cover
--     (rendered with the course's own 6 badges)
--   * short_description (owner's About + the existing platform / AI training links)
--   * description (Lesson + public outline), learning_outcomes cms_block
--   * trainerprofile: Dr. Alfred Ang paragraph 2 rewritten for the new topics (trainer_bio.py: OK, 3482 chars)
--   * URL rewrites: system rows renamed in place, every old path 301s to the new bare slug, legacy 301s
--     flattened to one hop
--   * search redirects: rows on the old URL -> the new URL; new-title terms added
--
-- SG-only (instance + store guard, SKU must exist) -> no-op on MY/GH. Idempotent.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026066894' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @ok  := (@e IS NOT NULL AND @sid IS NOT NULL AND IFNULL(@mms_instance, 'SG') = 'SG');
SET @et  := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_product');
SET @old := 'casl-ai-vibe-coding-for-ios-and-android-apps.html';
SET @new_slug := 'casl-mobile-apps-development-with-ai';
SET @new := CONCAT(@new_slug, '.html');
SET @new_title := 'Mobile Apps Development with AI';
SET @new_name  := CONCAT('CASL - ', @new_title);
SET @site := 'https://www.tertiarycourses.com.sg/';

-- ---------------------------------------------------------------- varchar attrs
UPDATE catalog_product_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id AND a.entity_type_id = @et
   SET v.value = CASE a.attribute_code
         WHEN 'name'             THEN @new_name
         WHEN 'url_key'          THEN @new_slug
         WHEN 'url_path'         THEN @new
         WHEN 'meta_title'       THEN 'Funded up to 70% CASL Mobile Apps Development with AI | Tertiary Courses Singapore'
         WHEN 'meta_description' THEN 'Mobile apps development with AI: vibe code iOS and Android apps, add APIs and databases, test and debug. Up to 70% CASL funding; SkillsFuture Credit claimable.'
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
SELECT @et, @a_ciu, 0, @e, 'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/TGS-2026066894-20261217-053419.png'
  FROM DUAL WHERE @ok AND @a_ciu IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);
DELETE FROM catalog_product_entity_varchar
 WHERE entity_id = @e AND attribute_id = @a_ciu AND store_id <> 0 AND @ok;

-- ---------------------------------------------------------------- text attrs
SET @a_mk := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='meta_keyword'      AND entity_type_id=@et AND backend_type='text');
SET @a_sd := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='short_description' AND entity_type_id=@et);
SET @a_ds := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='description'       AND entity_type_id=@et);
SET @a_tp := (SELECT attribute_id FROM eav_attribute WHERE attribute_code='trainerprofile'    AND entity_type_id=@et);

UPDATE catalog_product_entity_text SET value = 'mobile apps development course, mobile app development training Singapore, mobile apps development with AI, AI mobile app development, iOS and Android app development, vibe coding for mobile apps, CASL mobile app development course, SkillsFuture Credit course'
 WHERE attribute_id = @a_mk AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong>Mobile Apps Development with AI</strong> equips learners with the knowledge and practical skills to design, develop, test, and optimise mobile applications using AI-powered coding tools and vibe coding techniques. The course focuses on leveraging generative AI to simplify mobile app development, enabling learners to transform natural language instructions into functional applications with minimal manual coding.</p>
<p>Learners will explore the foundations of vibe coding, apply prompt engineering techniques to generate mobile interfaces and application logic, and integrate essential features such as navigation, databases, APIs, and third-party services. Through hands-on exercises, learners will use AI-assisted development tools to build and enhance mobile applications.</p>
<p>The course also covers testing, debugging, and performance optimisation of AI-generated applications, helping learners identify and resolve development issues efficiently. Emphasis is placed on responsible AI-assisted development, including data privacy, application security, intellectual property, and ethical considerations.</p>
<p>By the end of the course, learners will be able to develop functional mobile application prototypes, improve application performance, and apply AI-assisted development practices to accelerate mobile app innovation and productivity.</p>
<p>Want to go deeper on one platform? See <a href="/wsq-ai-vibe-coding-for-ios-mobile-apps-development.html">AI Vibe Coding for iOS Mobile Apps Development</a> and <a href="/wsq-ai-vibe-coding-for-android-apps-development.html">AI Vibe Coding for Android Apps Development</a>.</p>
<p>This course is part of our <a href="/artificial-intelligence-courses.html">AI training in Singapore</a>, where you can browse all our AI courses. See more <a href="/ai-vibe-coding-series.html">AI vibe coding courses</a>.</p>'
 WHERE attribute_id = @a_sd AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<!-- LSN_DATA: [{"title":"Topic 1 Vibe Coding Principles for Mobile Apps","subsecs":[{"title":"Principles of vibe coding and AI-assisted development","links":[]},{"title":"How a mobile app is put together: screens, logic and backend services","links":[]},{"title":"Setting up an AI-assisted build environment for iOS and Android apps","links":[]}]},{"title":"Topic 2 Prompt Engineering for Mobile Interfaces and Logic","subsecs":[{"title":"Prompt engineering techniques for mobile app builds","links":[]},{"title":"Generating mobile app interfaces and navigation flows","links":[]},{"title":"Generating and refining application logic","links":[]}]},{"title":"Topic 3 Developing and Integrating Mobile App Features","subsecs":[{"title":"Building app features with AI coding tools","links":[]},{"title":"Integrating APIs and databases","links":[]},{"title":"Connecting third-party services","links":[]}]},{"title":"Topic 4 Functional Testing of AI-Generated Mobile Apps","subsecs":[{"title":"Planning functional tests and test cases","links":[]},{"title":"Testing on iOS and Android devices and simulators","links":[]},{"title":"Evaluating usability, reliability and functionality","links":[]}]},{"title":"Topic 5 Debugging and Optimising Mobile App Performance","subsecs":[{"title":"Diagnosing application errors","links":[]},{"title":"Debugging AI-generated code with AI-assisted tools","links":[]},{"title":"Optimising mobile app performance","links":[]}]},{"title":"Topic 6 Responsible AI-Assisted Development","subsecs":[{"title":"Data privacy and application security","links":[]},{"title":"Intellectual property in AI-generated code","links":[]},{"title":"Ethical considerations and human review before release","links":[]}]}] -->
<p><strong>Topic 1 Vibe Coding Principles for Mobile Apps</strong></p>
<p><em>Principles of vibe coding and AI-assisted development</em></p>
<p><em>How a mobile app is put together: screens, logic and backend services</em></p>
<p><em>Setting up an AI-assisted build environment for iOS and Android apps</em></p>
<p><strong>Topic 2 Prompt Engineering for Mobile Interfaces and Logic</strong></p>
<p><em>Prompt engineering techniques for mobile app builds</em></p>
<p><em>Generating mobile app interfaces and navigation flows</em></p>
<p><em>Generating and refining application logic</em></p>
<p><strong>Topic 3 Developing and Integrating Mobile App Features</strong></p>
<p><em>Building app features with AI coding tools</em></p>
<p><em>Integrating APIs and databases</em></p>
<p><em>Connecting third-party services</em></p>
<p><strong>Topic 4 Functional Testing of AI-Generated Mobile Apps</strong></p>
<p><em>Planning functional tests and test cases</em></p>
<p><em>Testing on iOS and Android devices and simulators</em></p>
<p><em>Evaluating usability, reliability and functionality</em></p>
<p><strong>Topic 5 Debugging and Optimising Mobile App Performance</strong></p>
<p><em>Diagnosing application errors</em></p>
<p><em>Debugging AI-generated code with AI-assisted tools</em></p>
<p><em>Optimising mobile app performance</em></p>
<p><strong>Topic 6 Responsible AI-Assisted Development</strong></p>
<p><em>Data privacy and application security</em></p>
<p><em>Intellectual property in AI-generated code</em></p>
<p><em>Ethical considerations and human review before release</em></p>
'
 WHERE attribute_id = @a_ds AND entity_id = @e AND @ok;

UPDATE catalog_product_entity_text SET value = '<p><strong data-course-bio>Dr. Alfred Ang:</strong> Dr. Alfred Ang practises mobile app development with AI vibe coding every day, and his public work shows how far he has taken it. Among the 300+ public repositories on his GitHub are dozens of native apps he has built with AI coding assistants, using Swift and SwiftUI for iOS app development and Kotlin and Jetpack Compose for Android app development. They include tertiarycoursesapp and tertiarycoursesapp_android, the TC LMS SG learner apps that handle classes, digital attendance with check-in QR codes, class materials, course feedback and certificates; aiexamapp and aiexamapp_android, which run timed certification practice exams with per-domain score reports; tapcardapp, a business card scanner that uses on-device OCR; and plannerapp, an AI planner that turns speech, typed text or a screenshot into tasks and appointments. Many of these apps are live on the App Store and Google Play, published by Tertiary Infotech Academy Pte Ltd, and several talk to backend APIs that he also built, such as the AI-LMS-TMS training management system. A full-stack AI developer and Agentic AI solution architect, he is a Claude Certified Architect and a Claude Certified Associate. He is Managing Director, CIO, CTO and Chief Instructional Designer of Tertiary Infotech Academy Pte Ltd and founder of Tertiary Courses. He holds a PhD in Electrical Engineering from NUS, an MSc in Electrical and Electronic Engineering from NTU and a B.Sc (Hons) in Physics from NUS, has published more than 20 peer-reviewed papers and co-invented more than 20 US patents, and is a Microsoft Certified AI Engineer Associate (AI-102) and AWS Certified Solutions Architect.</p>

<p>In this course, Mobile Apps Development with AI, Dr. Ang teaches mobile apps development the way he practises it in his own projects, turning natural language instructions into working iOS and Android apps with AI coding tools. Topic 1 covers the principles of vibe coding and AI-assisted development, how a mobile app is put together from screens, logic and backend services, and setting up an AI-assisted build environment for iOS and Android app development. Topic 2 applies prompt engineering to generate mobile app interfaces, navigation flows and application logic. Topic 3 develops app features and integrates APIs, databases and third-party services. Topic 4 covers functional testing, from planning test cases to checking the app on devices and simulators and evaluating its usability, reliability and functionality. Topic 5 shows how to diagnose application errors, debug AI-generated code and optimise mobile app performance with AI-assisted tools, and Topic 6 covers responsible AI-assisted development, including data privacy, application security, intellectual property and ethical considerations. Because he has taken his own apps from a first prompt to store release, he can show learners real prompts that produce working screens, test cases that catch faults before release and the review steps that keep AI-generated code safe. As an ACTA-certified trainer and DACE-certified curriculum developer, he runs this mobile app development training in Singapore as a progressive build, so participants build a functional mobile app prototype step by step and leave with a prompting, testing and debugging workflow they can carry into future projects. To see his iOS and Android apps, explore his GitHub portfolio at https://github.com/alfredang and connect with him on LinkedIn at https://www.linkedin.com/in/angchewhoe/</p>'
 WHERE attribute_id = @a_tp AND entity_id = @e AND @ok
   AND LOCATE('Dr. Alfred Ang', value) > 0;

-- ---------------------------------------------------------------- learning outcomes block
UPDATE cms_block SET content = '<p>By end of the course, learners should be able to:</p>
<ul>
<li>LO1: Explain the principles of vibe coding and apply AI-assisted development techniques to create mobile applications.</li>
<li>LO2: Apply prompt engineering techniques to generate mobile app interfaces, navigation flows, and application logic.</li>
<li>LO3: Develop and integrate mobile application features, APIs, databases, and third-party services using AI coding tools.</li>
<li>LO4: Conduct functional testing and evaluate AI-generated mobile applications for usability, reliability, and functionality.</li>
<li>LO5: Diagnose application errors, debug AI-generated code, and optimise mobile app performance using AI-assisted tools.</li>
<li>LO6: Apply responsible AI-assisted development practices to address data privacy, application security, intellectual property, and ethical considerations.</li>
</ul>', update_time = NOW()
 WHERE identifier = 'course_TGS-2026066894_learning_outcomes' AND @ok;

-- ---------------------------------------------------------------- URL rewrites
DROP TEMPORARY TABLE IF EXISTS tmp_1310_old;
CREATE TEMPORARY TABLE tmp_1310_old (store_id SMALLINT, request_path VARCHAR(255));
INSERT INTO tmp_1310_old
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
       'TGS-2026066894 converted: AI Vibe Coding for iOS and Android Apps -> Mobile Apps Development with AI'
  FROM tmp_1310_old o;
DROP TEMPORARY TABLE IF EXISTS tmp_1310_old;

-- ---------------------------------------------------------------- search redirects
UPDATE catalogsearch_query
   SET redirect = CONCAT(@site, @new)
 WHERE redirect = CONCAT(@site, @old) AND @ok;

INSERT INTO catalogsearch_query (query_text, num_results, popularity, redirect, store_id, display_in_terms, is_active, is_processed, updated_at)
SELECT t.q, 1, 0, CONCAT(@site, @new), @sid, 1, 1, 1, NOW()
  FROM (SELECT 'Mobile Apps Development with AI' AS q
        UNION ALL SELECT 'CASL - Mobile Apps Development with AI'
        UNION ALL SELECT 'CASL Mobile Apps Development with AI'
        UNION ALL SELECT 'mobile app development with ai') t
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM (SELECT query_text, store_id FROM catalogsearch_query) x
                    WHERE x.store_id = @sid AND LOWER(TRIM(x.query_text)) = LOWER(t.q));
