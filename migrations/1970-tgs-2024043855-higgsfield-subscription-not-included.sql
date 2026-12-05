-- 1970: TGS-2024043855 "Creating Engaging Videos with Generative AI (GenAI)" (owner request, 2 Dec 2026).
--       The course fee does not cover a Higgsfield subscription (see the course_TGS-2024043855_disclaimer
--       block), so the course copy now reads "Higgsfield (subscription not included) or other AI video
--       tools such as Meta Muse":
--
--   * short_description (What's This Course About): first sentence
--   * prerequisite (Software): the "Higgsfield account on a paid plan" line
--
-- SG only (@mms_instance = 'SG', and TGS- SKUs exist only on SG). Peer-safe and idempotent: each REPLACE
-- touches only a store-0 value that still holds the exact old wording, so a later rewrite of the copy is
-- never reverted and a re-run changes nothing.

SET @e := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2024043855' LIMIT 1);
SET @ok := (@e IS NOT NULL AND @mms_instance = 'SG');
SET @a_short  := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'short_description');
SET @a_prereq := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'prerequisite');

SET @old_short := 'done end to end in <strong>Higgsfield</strong>. You brief';
SET @new_short := 'done end to end in <strong>Higgsfield</strong> (subscription not included) or other AI video tools such as <strong>Meta Muse</strong>. You brief';

SET @old_prereq := 'account on a paid plan: every lab runs on higgsfield.ai (sign-up is covered on Day 1)';
SET @new_prereq := 'account (subscription not included in the course fee), or other AI video tools such as Meta Muse (sign-up is covered on Day 1)';

UPDATE catalog_product_entity_text
   SET value = REPLACE(value, @old_short, @new_short)
 WHERE @ok AND entity_id = @e AND store_id = 0 AND attribute_id = @a_short
   AND INSTR(value, @old_short) > 0;

UPDATE catalog_product_entity_text
   SET value = REPLACE(value, @old_prereq, @new_prereq)
 WHERE @ok AND entity_id = @e AND store_id = 0 AND attribute_id = @a_prereq
   AND INSTR(value, @old_prereq) > 0;
