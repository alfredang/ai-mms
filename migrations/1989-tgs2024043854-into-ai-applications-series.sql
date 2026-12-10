-- 1989: add TGS-2024043854 "WSQ - Build a Human-AI Workforce with Autonomous AI
-- Agents" to the AI Applications Series category (url_key ai-applications-series),
-- owner request 10 Dec 2026.
--
-- Order rule (category-ordering skill, 1951): funded courses with the Free AI
-- Subscription badge first, then other funded (TGS-) courses, then non-WSQ (C-).
-- The course carries the badge, so it goes straight after the last badged funded
-- course already in the category (or first, if none): every row from that
-- position down moves one place, keeping its relative order. Never MAX+1.
--
-- SG-ONLY (partner sites have no TGS- courses). Idempotent: nothing moves once
-- the course is a member. Post-apply: cache flush.

SET @e   := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2024043854' LIMIT 1);
SET @sid := (SELECT store_id FROM core_store WHERE code = 'singapore' LIMIT 1);
SET @cat := (
  SELECT v.entity_id FROM catalog_category_entity_varchar v
  JOIN eav_attribute a ON a.attribute_id = v.attribute_id
   AND a.entity_type_id = 3 AND a.attribute_code = 'url_key'
  WHERE v.store_id = 0 AND v.value = 'ai-applications-series' LIMIT 1);
SET @member := (SELECT COUNT(*) FROM catalog_category_product WHERE category_id = @cat AND product_id = @e);
SET @ok := (@e IS NOT NULL AND @sid IS NOT NULL AND @cat IS NOT NULL AND @member = 0
            AND IFNULL(@mms_instance, 'SG') = 'SG');

-- first position after the badged funded block, computed per table (the base
-- table and the storefront index number rows differently); MIN if none badged
SET @pos_b := (
  SELECT IFNULL(
    (SELECT MAX(cp.position) + 1 FROM catalog_category_product cp
       JOIN catalog_product_entity p ON p.entity_id = cp.product_id
       JOIN tag_relation tr ON tr.product_id = p.entity_id
       JOIN tag t ON t.tag_id = tr.tag_id AND t.status = 1 AND t.name = 'Free AI Subscription'
      WHERE cp.category_id = @cat AND p.sku LIKE 'TGS-%'),
    (SELECT IFNULL(MIN(position), 1) FROM catalog_category_product WHERE category_id = @cat)));
SET @pos_i := (
  SELECT IFNULL(
    (SELECT MAX(ci.position) + 1 FROM catalog_category_product_index ci
       JOIN catalog_product_entity p ON p.entity_id = ci.product_id
       JOIN tag_relation tr ON tr.product_id = p.entity_id
       JOIN tag t ON t.tag_id = tr.tag_id AND t.status = 1 AND t.name = 'Free AI Subscription'
      WHERE ci.category_id = @cat AND ci.store_id = @sid AND p.sku LIKE 'TGS-%'),
    (SELECT IFNULL(MIN(position), 1) FROM catalog_category_product_index WHERE category_id = @cat AND store_id = @sid)));

UPDATE catalog_category_product SET position = position + 1
 WHERE @ok AND category_id = @cat AND position >= @pos_b;
UPDATE catalog_category_product_index SET position = position + 1
 WHERE @ok AND category_id = @cat AND store_id = @sid AND position >= @pos_i;

INSERT IGNORE INTO catalog_category_product (category_id, product_id, position)
SELECT @cat, @e, @pos_b FROM catalog_category_entity WHERE @ok AND entity_id = @cat;

INSERT INTO catalog_category_product_index (category_id, product_id, position, is_parent, store_id, visibility)
SELECT @cat, @e, @pos_i, 1, @sid, 4 FROM catalog_category_entity WHERE @ok AND entity_id = @cat
ON DUPLICATE KEY UPDATE position = VALUES(position), is_parent = 1;
