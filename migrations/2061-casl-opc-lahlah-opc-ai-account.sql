-- 2061: TGS-2026066850 - LahLah OPC needs one AI account (owner request 2 Jan 2027). Says so in
-- "Minimum Software/Hardware Requirement" and on both Software Download rows (follows 2060).
-- The app takes a Claude or OpenAI (ChatGPT) subscription, or an API key; it has no Google Gemini
-- key, so the example is OpenRouter, which the labs use. SG-ONLY. Idempotent.

SET @e  := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026066850' LIMIT 1);
SET @sg := (IFNULL(@mms_instance, 'SG') = 'SG');
SET @a_pre := (SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'prerequisite' AND entity_type_id = 4 LIMIT 1);

UPDATE catalog_product_entity_text t
   SET t.value = REPLACE(t.value, '<p><strong>Hardware:</strong> Windows 10 or 11 laptop',
     '<p><strong>AI account:</strong> LahLah OPC also needs one AI account to do the thinking: a ChatGPT or Claude subscription, or an API key such as OpenRouter (free models available).</p><p><strong>Hardware:</strong> Windows 10 or 11 laptop')
 WHERE @sg AND t.entity_id = @e AND t.attribute_id = @a_pre AND t.store_id = 0
   AND LOCATE('AI account to do the thinking', t.value) = 0;

UPDATE course_courseware
   SET software_downloads = REPLACE(REPLACE(software_downloads,
       'then Run anyway."}', 'then Run anyway. Needs one AI account: ChatGPT or Claude, or an API key."}'),
       'into Applications."}', 'into Applications. Needs one AI account: ChatGPT or Claude, or an API key."}')
 WHERE @sg AND product_id = @e AND LOCATE('Needs one AI account', software_downloads) = 0;
