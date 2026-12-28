-- 2048: Featured review -- WhatsApp testimonial from Jian Wu, a learner of
-- Dr Alfred Ang's 26 Dec 2026 Agentic AI Applications with Claude Code class
-- (TGS-2025052468).
--
-- Seeds the learner's WhatsApp messages to the trainer (10:48 PM to 10:53 PM,
-- sent after deploying the web application built in class) as one approved
-- product review flagged `is_featured = 1` (same pattern as 1903/1917), so it
-- shows on the homepage "What our learners say" strip, /testimonials, and the
-- course's own review list.
--
-- Review text is the learner's own wording, the four messages joined in the
-- order sent. The address of the learner's own application is left out.
-- ASCII-only (apply.php connects utf8, NOT utf8mb4).
--
-- Also rebuilds the course's `review_entity_summary` row from the live
-- review/vote data -- raw-SQL seeds bypass Magento's aggregate().
--
-- Partner safety: every statement is gated on @sg (store_id 1 = 'singapore'),
-- false on partner servers, so the file no-ops there. `@rid1` is derived from
-- ROW_COUNT() so a skipped seed can never attach detail/votes to an unrelated
-- review. The NOT EXISTS guard keys on nickname + title. Idempotent.

SET @sg := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');

-- Review -- Jian Wu (WSQ Agentic AI Applications with Claude Code, 5*)
INSERT INTO review (created_at, entity_id, entity_pk_value, status_id, is_featured)
SELECT '2026-12-27 22:48:00',
       (SELECT entity_id FROM review_entity WHERE entity_code = 'product'),
       e.entity_id, 1, 1
FROM catalog_product_entity e
WHERE @sg > 0
  AND e.sku = 'TGS-2025052468'
  AND NOT EXISTS (
      SELECT 1 FROM review r
      JOIN review_detail d ON d.review_id = r.review_id
      WHERE d.nickname = 'Jian Wu'
        AND d.title = 'Deployed my web application after the course'
        AND r.entity_pk_value = e.entity_id
  );
SET @rid1 := IF(ROW_COUNT() > 0, LAST_INSERT_ID(), 0);
INSERT INTO review_detail (review_id, store_id, title, detail, nickname, customer_id)
SELECT @rid1, 1,
       'Deployed my web application after the course',
       'Dear Dr. Alfred, I am excited to tell you that I have successfully deployed my web application. I tested, and everything runs the same as on my local laptop. NEON database and Vercel you suggested are what I needed for my web application. Without taking your course, I wouldn''t be able to accomplish it. Thank you so much. I am going to do the next application, which is finding the common mistakes in my students'' coursework.',
       'Jian Wu', NULL
FROM dual WHERE @rid1 > 0;
INSERT INTO review_store (review_id, store_id)
SELECT @rid1, s.store_id FROM core_store s
WHERE s.store_id IN (0, 1) AND @rid1 > 0
ON DUPLICATE KEY UPDATE review_store.store_id = review_store.store_id;

-- Star rating -- 5 stars on every rating question
INSERT INTO rating_option_vote
    (option_id, remote_ip, remote_ip_long, customer_id, entity_pk_value, rating_id, review_id, percent, value)
SELECT ro.option_id, '', 0, NULL, r.entity_pk_value, ro.rating_id, r.review_id, 100, 5
FROM review r
JOIN review_detail d ON d.review_id = r.review_id
JOIN catalog_product_entity e ON e.entity_id = r.entity_pk_value
JOIN rating rt ON rt.entity_id = (SELECT entity_id FROM review_entity WHERE entity_code = 'product')
JOIN rating_option ro ON ro.rating_id = rt.rating_id AND ro.value = 5
WHERE @sg > 0
  AND r.is_featured = 1
  AND e.sku = 'TGS-2025052468'
  AND d.nickname = 'Jian Wu'
  AND d.title = 'Deployed my web application after the course'
  AND NOT EXISTS (
      SELECT 1 FROM rating_option_vote v
      WHERE v.review_id = r.review_id AND v.rating_id = ro.rating_id
  );

-- Rebuild review_entity_summary for the course
SET @p1 := (SELECT entity_id FROM catalog_product_entity WHERE sku = 'TGS-2025052468');
UPDATE review_entity_summary res
JOIN (
    SELECT COUNT(DISTINCT r.review_id) AS cnt, ROUND(AVG(v.percent)) AS avg_pct
    FROM review r
    LEFT JOIN rating_option_vote v ON v.review_id = r.review_id
    WHERE r.entity_pk_value = @p1 AND r.status_id = 1
) agg
SET res.reviews_count  = agg.cnt,
    res.rating_summary = COALESCE(agg.avg_pct, res.rating_summary)
WHERE @sg > 0
  AND res.entity_pk_value = @p1
  AND res.entity_type = (SELECT entity_id FROM review_entity WHERE entity_code = 'product');
