-- 1987: add TGS-2024042309 "WSQ - Develop AI Agents with OpenAI Agent Development
-- Kit" to the Codex AI Series category (url_key codex-ai-series).
--
-- The category is mixed (TGS- then C-) and hand-curated, so the course goes at
-- the END of the funded block: the non-WSQ rows move down one place, keeping
-- their curated order, and the course takes the first freed position. Never
-- MAX(position)+1 (that would list a funded course under the C- block).
--
-- SG-ONLY (partner sites have no TGS- courses). Idempotent: nothing moves once
-- the course is a member. Post-apply: cache flush.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2024042309' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @cat := (
  SELECT v.entity_id FROM catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   AND a.entity_type_id = 3 AND a.attribute_code = 'url_key'
  WHERE v.store_id = 0 AND v.value = 'codex-ai-series' LIMIT 1);
SET @member := (SELECT COUNT(*) FROM catalog_category_product WHERE category_id = @cat AND product_id = @e);
SET @ok := (@e IS NOT NULL AND @sid IS NOT NULL AND @cat IS NOT NULL AND @member = 0
            AND IFNULL(@mms_instance, 'SG') = 'SG');

-- first non-funded position; an all-funded category falls back to the end
SET @pos := (
  SELECT IFNULL(
    (SELECT MIN(cp.position) FROM catalog_category_product cp
       JOIN catalog_product_entity p ON p.entity_id = cp.product_id
      WHERE cp.category_id = @cat AND p.sku NOT LIKE 'TGS-%'),
    (SELECT IFNULL(MAX(position), 0) + 1 FROM catalog_category_product WHERE category_id = @cat)));

UPDATE catalog_category_product SET position = position + 1
 WHERE @ok AND category_id = @cat AND position >= @pos;
UPDATE catalog_category_product_index SET position = position + 1
 WHERE @ok AND category_id = @cat AND store_id = @sid AND position >= @pos;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT @cat, @e, @pos FROM catalog_category_entity WHERE @ok AND entity_id = @cat;

INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT @cat, @e, @pos, 1, @sid, 4 FROM catalog_category_entity WHERE @ok AND entity_id = @cat
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;
