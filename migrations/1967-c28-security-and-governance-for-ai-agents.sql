-- 1967: C28 "AI Agent Security" -> "Security and Governance for AI Agents" (owner request, 30 Nov 2026),
--       the non-WSQ twin of TGS-2025060473 (1 day, courseware v3.1).
--
--   * name, image labels, meta_title, meta_description, meta_keyword
--   * url_key ai-agent-security -> security-and-governance-for-ai-agents; url_path deleted at every scope
--     so the URL Rewrites indexer regenerates it
--   * every system rewrite on an old ai-agent-security.html path becomes a 301 to the same path on the new
--     slug, and every older custom redirect that pointed at an ai-agent-security.html path is repointed at
--     the new path (no redirect chains); the new bare system rewrite is seated now
--   * short_description + description (topics) rewritten for courseware v3.x
--   * course_image_url -> new branded cover (MMD_CourseImage_Model_Cover, no funding chips)
--
-- R2 object (HTTP 200 checked before writing): course-covers/C28-20261130-035606.png
-- Slug collision check: 0 exact rows for security-and-governance-for-ai-agents(.html) in
-- catalog_product_entity_varchar and core_url_rewrite (local, 30 Nov 2026).
-- Store-agnostic: keyed on SKU C28 and on the product's own rewrite rows, so it is a no-op on a site
-- without C28 and follows each site's own store ids. Idempotent: re-runnable.

SET @e := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'C28' LIMIT 1);
SET @ok := (@e IS NOT NULL);
SET @old := 'ai-agent-security.html';
SET @new := 'security-and-governance-for-ai-agents.html';

SET @a_name    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'name');
SET @a_urlkey  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_key');
SET @a_urlpath := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_path');
SET @a_mtitle  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_title');
SET @a_mdesc   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_description');
SET @a_mkey    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'meta_keyword');
SET @a_short   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'short_description');
SET @a_desc    := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'description');
SET @a_cover   := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'course_image_url');
SET @a_il      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'image_label');
SET @a_sl      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'small_image_label');
SET @a_tl      := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'thumbnail_label');

-- 1. Varchar attributes at store 0
INSERT INTO catalog_product_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, v.a, 0, @e, v.val FROM (
          SELECT @a_name   AS a, 'Security and Governance for AI Agents' AS val
    UNION SELECT @a_urlkey,     'security-and-governance-for-ai-agents'
    UNION SELECT @a_mtitle,     'Security and Governance for AI Agents Course'
    UNION SELECT @a_mdesc,      'Security and governance for AI agents, hands-on: hidden-text prompt injection, jailbreaks, data leak and exfiltration, guardrails, an IMDA-based governance report and an incident report, with a simulator.'
    UNION SELECT @a_cover,      'https://pub-77c0dec029944b0386e40673ce81081f.r2.dev/course-covers/C28-20261130-035606.png'
    UNION SELECT @a_il,         'Security and Governance for AI Agents'
    UNION SELECT @a_sl,         'Security and Governance for AI Agents'
    UNION SELECT @a_tl,         'Security and Governance for AI Agents'
) v WHERE @ok AND v.a IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_varchar
 WHERE @ok AND entity_id = @e AND store_id <> 0
   AND attribute_id IN (@a_name, @a_urlkey, @a_mtitle, @a_mdesc, @a_cover, @a_il, @a_sl, @a_tl);

-- 2. url_path at every scope (the indexer regenerates it)
DELETE FROM catalog_product_entity_varchar WHERE @ok AND entity_id = @e AND attribute_id = @a_urlpath;

-- 3. Rewrites. (a) older custom redirects that land on an old path: point them at the new path.
UPDATE core_url_rewrite
   SET target_path = CONCAT(LEFT(target_path, CHAR_LENGTH(target_path) - CHAR_LENGTH(@old)), @new)
 WHERE @ok AND is_system = 0 AND options LIKE '%R%'
   AND (target_path = @old OR target_path LIKE CONCAT('%/', @old));

-- (b) this product's system rewrites on an old path become 301s to the same path on the new slug.
UPDATE core_url_rewrite
   SET is_system = 0, options = 'RP',
       id_path = CONCAT('c28-retitle/', id_path),
       target_path = CONCAT(LEFT(request_path, CHAR_LENGTH(request_path) - CHAR_LENGTH(@old)), @new),
       description = '1967: C28 retitled AI Agent Security -> Security and Governance for AI Agents'
 WHERE @ok AND product_id = @e AND is_system = 1
   AND (request_path = @old OR request_path LIKE CONCAT('%/', @old));

-- (c) seat the new bare system rewrite on every store that had one (the indexer adds the category paths).
INSERT IGNORE INTO core_url_rewrite (store_id, category_id, product_id, id_path, request_path, target_path, is_system, options)
SELECT DISTINCT r.store_id, NULL, @e, CONCAT('product/', @e), @new, CONCAT('catalog/product/view/id/', @e), 1, NULL
  FROM core_url_rewrite r
 WHERE @ok AND r.product_id = @e AND r.request_path = @old AND r.is_system = 0
   AND NOT EXISTS (SELECT 1 FROM (SELECT * FROM core_url_rewrite) x WHERE x.store_id = r.store_id AND x.request_path = @new);

-- 4. Text attributes: meta_keyword, About (short_description) and topics (description)
INSERT INTO catalog_product_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 4, t.a, 0, @e, t.val FROM (
    SELECT @a_mkey AS a,
           'security and governance for AI agents, AI agent security course, prompt injection training, hidden text prompt injection, AI jailbreak, data exfiltration, AI guardrails, IMDA agentic AI governance, AI incident report, Singapore' AS val
    UNION SELECT @a_short,
           '<p><strong>Security and governance for AI agents</strong> starts with one uncomfortable fact: an AI agent cannot reliably tell your instructions from an attacker''s. In this hands-on day you build with an agent, break agents the way attackers do, then guard and govern them.</p>\n<p>You begin with how always-on AI agents work, from OpenClaw to <strong>Hermes Agent</strong> and hosted agents, and put one to work: Hermes builds a website for a fictitious financial planning firm, a script checks it, and you publish it on a public <strong>Hugging Face Space</strong>.</p>\n<p>Then you break agents. In the course <strong>simulator</strong> you see how attackers hide instructions in white text, invisible CSS and zero-width characters, and you try role-play, test mode and fake authority. You repeat the attacks on Hermes, fix each one in code and score the result again. You see how <strong>data exfiltration</strong> works: the six common methods, the lethal trifecta that turns an agent into a thief, and the controls that stop it.</p>\n<p>Finally you guard and govern. You install input and output <strong>guardrails</strong> as Hermes hooks that block, escalate to a human and log every trace; run a paired-case <strong>bias test</strong>; write an <strong>AI Governance Report</strong> on IMDA''s Model AI Governance Framework for Agentic AI; then simulate a 2am attack, trace it and write the <strong>incident report</strong> under the PDPA.</p>\n<p>No coding is needed. Seven labs, each one folder with mock data, scripts and a PDF of prompts.</p>'
    UNION SELECT @a_desc,
           '<!-- LSN_DATA: [{"title": "Topic 1: Human-AI Collaboration and Always-On AI Agents", "subsecs": []}, {"title": "Topic 2: AI Agent Vulnerabilities: Prompt Injection, Jailbreak, Data Leak and Data Exfiltration", "subsecs": []}, {"title": "Topic 3: AI Governance and Security: Guardrails, IMDA Governance and Incident Response", "subsecs": []}] -->\n<p><strong>Topic 1: Human-AI Collaboration and Always-On AI Agents</strong></p>\n<p><strong>Topic 2: AI Agent Vulnerabilities: Prompt Injection, Jailbreak, Data Leak and Data Exfiltration</strong></p>\n<p><strong>Topic 3: AI Governance and Security: Guardrails, IMDA Governance and Incident Response</strong></p>\n'
) t WHERE @ok AND t.a IS NOT NULL
ON DUPLICATE KEY UPDATE value = VALUES(value);

DELETE FROM catalog_product_entity_text
 WHERE @ok AND entity_id = @e AND attribute_id IN (@a_short, @a_desc, @a_mkey) AND store_id <> 0;
