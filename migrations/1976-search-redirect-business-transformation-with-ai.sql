-- Search redirect: "business transformation with ai" -> WSQ Business Transformation with
-- Agentic AI and AI Agents (TGS-2024049182). Applied live on SG prod 2026-12-04; this file
-- keeps a rebuilt DB in the same state. CORRECTION (was the non-WSQ
-- business-transformation-with-ai-agents.html), so exact term only + NULL-safe overwrite;
-- other "business transformation ..." rows point at their own courses on purpose.
SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @tgt := 'https://www.tertiarycourses.com.sg/wsq-business-transformation-with-agentic-ai-and-ai-agents.html';

UPDATE catalogsearch_query
SET redirect = @tgt, num_results = 1, is_processed = 1
WHERE @sg = 1
  AND store_id = 1
  AND REPLACE(REPLACE(LOWER(TRIM(query_text)), '-', ''), ' ', '') = 'businesstransformationwithai'
  AND NOT (redirect <=> @tgt);
