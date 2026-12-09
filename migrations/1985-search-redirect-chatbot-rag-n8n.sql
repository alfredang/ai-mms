-- Search term "chatbot" (also "chat bot" / "chat-bot") -> WSQ - Build a Professional RAG Chatbot
-- with n8n (TGS-2024042306). User request 2026-12-08. Applied live on SG prod the same day;
-- this keeps a rebuilt DB in the same state.
-- Exact term only: other chatbot terms (Copilot Studio, Dialogflow, LLM chatbot titles) keep
-- their own course redirects. SG only: the TGS- course does not exist on MY / GH.
SET @sg  := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @tgt := 'https://www.tertiarycourses.com.sg/wsq-build-a-professional-rag-chatbot-with-n8n.html';

UPDATE catalogsearch_query
SET redirect = @tgt, num_results = 1, is_processed = 1
WHERE @sg = 1
  AND store_id = 1
  AND NOT (redirect <=> @tgt)
  AND REPLACE(REPLACE(LOWER(TRIM(query_text)), '-', ''), ' ', '') = 'chatbot';
