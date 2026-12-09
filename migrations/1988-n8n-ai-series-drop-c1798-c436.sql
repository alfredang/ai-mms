-- 1988: take two non-WSQ courses out of the n8n AI Series category
-- (url_key n8n-ai-automations-courses):
--   C1798 "Agentic AI for Digital Marketing"
--   C436  "Agentic AI for Video Creation"
-- Neither is an n8n course page the series should list (user request 2026-12-09).
-- Category membership only: both courses stay enabled, visible and in their
-- other categories (Agentic AI Series etc.). The WSQ twin TGS-2023036088 stays.
-- The category copy no longer mentions digital marketing.
--
-- SG-ONLY (partner category trees differ). Idempotent. Post-apply: cache flush.

SET @cat := IF(IFNULL(@mms_instance, 'SG') = 'SG', (
  SELECT v.entity_id FROM catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   AND a.entity_type_id = 3 AND a.attribute_code = 'url_key'
  WHERE v.store_id = 0 AND v.value = 'n8n-ai-automations-courses' LIMIT 1), NULL);

DELETE cp FROM catalog_category_product cp
JOIN catalog_product_entity p ON p.entity_id = cp.product_id
WHERE @cat IS NOT NULL AND cp.category_id = @cat AND TRIM(p.sku) IN ('C1798', 'C436');

DELETE ci FROM catalog_category_product_index ci
JOIN catalog_product_entity p ON p.entity_id = ci.product_id
WHERE @cat IS NOT NULL AND ci.category_id = @cat AND TRIM(p.sku) IN ('C1798', 'C436');

-- Copy: drop "digital marketing" (peer-safe: only touches the 1986 wording).
SET @a_desc := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'description');
UPDATE catalog_category_entity_text
SET value = REPLACE(value, 'business processes, email marketing, digital marketing and video creation', 'business processes, email marketing and video creation')
WHERE @cat IS NOT NULL AND entity_id = @cat AND store_id = 0 AND attribute_id = @a_desc;

-- Guarded flat mirror (store 1) so the copy renders before the reindex.
SET @has_flat := (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'catalog_category_flat_store_1');
SET @sql := IF(@has_flat > 0 AND @cat IS NOT NULL,
  'UPDATE catalog_category_flat_store_1 SET description = REPLACE(description, ''business processes, email marketing, digital marketing and video creation'', ''business processes, email marketing and video creation'') WHERE entity_id = @cat',
  'DO 0');
PREPARE s FROM @sql;
EXECUTE s;
DEALLOCATE PREPARE s;
