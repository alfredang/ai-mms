-- Search-term redirect (SG): "AI Security for Autonomous AI Agents" and
-- "Security for Autonomous AI Agents" -> WSQ TGS-2025060473.
-- Exact terms only (spaces/hyphens ignored, singular/plural and "wsq" prefix),
-- so the sibling "Security Operations for Autonomous AI Agents" (TGS-2024042604)
-- keeps its own redirect. NULL-safe guard: fills empty rows, overwrites wrong ones.
SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @tgt := 'https://www.tertiarycourses.com.sg/wsq-ai-security-for-autonomous-ai-agents.html';

UPDATE catalogsearch_query
SET redirect = @tgt, num_results = 1, is_processed = 1
WHERE @sg = 1
  AND store_id = 1
  AND NOT (redirect <=> @tgt)
  AND REPLACE(REPLACE(LOWER(TRIM(query_text)), '-', ''), ' ', '') IN (
    'aisecurityforautonomousaiagents',
    'aisecurityforautonomousaiagent',
    'wsqaisecurityforautonomousaiagents',
    'wsqaisecurityforautonomousaiagent',
    'securityforautonomousaiagents',
    'securityforautonomousaiagent'
  );
