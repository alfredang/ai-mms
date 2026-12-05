-- Search redirect: "openai sdk" -> WSQ Develop AI Agents with OpenAI Agent Development Kit.
-- Applied live on SG prod 2026-12-05; this file keeps a rebuilt DB in the same state.
-- CORRECTION (was the non-WSQ develop-multi-agent-systems-with-openai-agent-sdk.html and the
-- AI category), so exact variants only + NULL-safe overwrite.
SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @tgt := 'https://www.tertiarycourses.com.sg/wsq-develop-ai-agents-with-openai-agent-development-kit.html';

UPDATE catalogsearch_query
SET redirect = @tgt, num_results = 1, is_processed = 1
WHERE @sg = 1
  AND store_id = 1
  AND REPLACE(REPLACE(LOWER(TRIM(query_text)), '-', ''), ' ', '') IN ('openaisdk', 'openaiagentsdk', 'openaiagentssdk')
  AND NOT (redirect <=> @tgt);
