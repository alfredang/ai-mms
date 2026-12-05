-- Search redirect: "higgsfield" (and its variants) -> WSQ Creating Engaging Videos with
-- Generative AI (GenAI), TGS-2024043855. User request 2026-12-03. Applied live on SG prod
-- first; this keeps a rebuilt DB in the same state.
-- Correction, not a fill: prod rows pointed at the wsq-funded-courses.html fallback, so the
-- NULL-safe guard overwrites them. "higgsfield" is a brand name, so the pattern is tight.
-- SG only: TGS- courses do not exist on MY/GH.

SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @tgt := 'https://www.tertiarycourses.com.sg/wsq-creating-engaging-videos-with-generative-ai-genai.html';

UPDATE catalogsearch_query
SET redirect = @tgt, num_results = 1, is_processed = 1
WHERE @sg = 1
  AND store_id = 1
  AND NOT (redirect <=> @tgt)
  AND (LOWER(query_text) LIKE '%higgsfield%'
       OR LOWER(query_text) LIKE '%higgs field%'
       OR LOWER(query_text) LIKE '%higsfield%');
