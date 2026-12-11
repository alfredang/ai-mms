-- TGS-2025052468 "Agentic AI Applications with Claude Code": new course topics
--   Topic 1: Claude Code Fundamentals
--   Topic 2: Commands, Tools and Skills          (was "Tools and Commands")
--   Topic 3: Agents, Hooks and AI Security       (was "RAG, Skills and Agents")
-- Public outline, Lesson (LSN_DATA) topic titles, Topic 3 quiz title, and the two
-- About sentences that describe Topics 2 and 3. Lesson assets are untouched.
-- SG only; no-op elsewhere. Idempotent.

SET @is_sg := (IFNULL(@mms_instance, 'SG') = 'SG' AND EXISTS (SELECT 1 FROM core_store WHERE code = 'singapore'));
SET @pid  := IF(@is_sg, (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2025052468' LIMIT 1), NULL);
SET @desc := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'description');
SET @abt  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'short_description');

SET @outline := '\n<p><strong>Topic 1: Claude Code Fundamentals</strong></p>\n<p><em>Vibe Coding with Claude Code</em></p>\n<p><em>Initialise Claude Code</em></p>\n<p><em>Operation Modes</em></p>\n<p><em>Context Engineering and Memory Management</em></p>\n<p><strong>Topic 2: Commands, Tools and Skills</strong></p>\n<p><em>Custom Slash Commands</em></p>\n<p><em>Tools &amp; MCP</em></p>\n<p><em>Agent Skills</em></p>\n<p><strong>Topic 3: Agents, Hooks and AI Security</strong></p>\n<p><em>Sub Agents</em></p>\n<p><em>Hooks</em></p>\n<p><em>AI Security</em></p>\n';

-- 1. Lesson topic titles (inside the LSN_DATA marker)
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(REPLACE(REPLACE(value,
         'Topic 2: Tools and Commands', 'Topic 2: Commands, Tools and Skills'),
         'Topic 3: RAG, Skills and Agents', 'Topic 3: Agents, Hooks and AI Security'),
         'Topic 3: Agents, Hooks and Security', 'Topic 3: Agents, Hooks and AI Security'),
         'Topic 3 quiz: Agents, Hooks and Security', 'Topic 3 quiz: Agents, Hooks and AI Security')
 WHERE entity_id = @pid AND attribute_id = @desc;

-- 2. Public outline (everything after the LSN_DATA marker)
UPDATE catalog_product_entity_text
   SET value = CONCAT(SUBSTRING_INDEX(value, '-->', 1), '-->', @outline)
 WHERE entity_id = @pid AND attribute_id = @desc AND value LIKE '<!-- LSN_DATA:%-->%';

-- 3. About: skills now sit in Topic 2, AI security in Topic 3
UPDATE catalog_product_entity_text
   SET value = REPLACE(REPLACE(value,
         'through the <strong>Model Context Protocol (MCP)</strong>.</p>',
         'through the <strong>Model Context Protocol (MCP)</strong>. You also package repeatable know-how as reusable <strong>skills</strong>.</p>'),
         'You build <strong>RAG</strong> pipelines and reusable <strong>skills</strong>, delegate tasks to <strong>sub-agents</strong>, and use <strong>hooks</strong> to automate and control agentic workflows.',
         'You delegate tasks to <strong>sub-agents</strong>, use <strong>hooks</strong> to automate and control agentic workflows, and apply <strong>AI security</strong> principles before you deploy.')
 WHERE entity_id = @pid AND attribute_id = @abt;

-- 4. Topic 3 quiz title
UPDATE mmd_lesson_quiz
   SET title = 'Topic 3 quiz: Agents, Hooks and AI Security'
 WHERE product_id = @pid AND title = 'Topic 3 quiz: Agents, Hooks and Security';
