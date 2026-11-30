-- 1968: C28 follow-up to 1967 (30 Nov 2026): the course's trainer bios (trainerprofile) still named the old
--       title five times ("In AI Agent Security, ..."). Case-sensitive REPLACE on C28's own rows only, so the
--       lowercase search phrase "AI agent security" elsewhere is untouched. Keyed on SKU C28 (SG, MY, GH alike);
--       no-op where the text is absent. Idempotent.
SET @e := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'C28' LIMIT 1);
SET @a_tp := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'trainerprofile');
UPDATE catalog_product_entity_text
   SET value = REPLACE(value, 'AI Agent Security', 'Security and Governance for AI Agents')
 WHERE @e IS NOT NULL AND @a_tp IS NOT NULL AND entity_id = @e AND attribute_id = @a_tp
   AND value LIKE BINARY '%AI Agent Security%';
