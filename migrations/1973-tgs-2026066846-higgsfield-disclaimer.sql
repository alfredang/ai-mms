-- 1973: TGS-2026066846 "CASL - Create Micro Drama with AI" (owner request, 3 Dec 2026).
--       Adds the course page Disclaimer card (cms block course_TGS-2026066846_disclaimer, rendered by
--       catalog/product/view.phtml under Course Brochure), same wording as the Higgsfield video courses
--       TGS-2024043855 / TGS-2023036088: the course fee does not cover a Higgsfield subscription, and
--       learners without one use free AI video tools such as Meta Muse.
--
-- SG only (@mms_instance = 'SG'; TGS- SKUs exist only on SG). Applied live on SG prod first; this file
-- keeps a rebuilt DB in step. Idempotent and peer-safe: the block is inserted only when no block with
-- that identifier exists, so a later edit made in Edit Course is never overwritten.

SET @ok := (@mms_instance = 'SG'
            AND EXISTS (SELECT 1 FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026066846'));

INSERT INTO cms_block (title, identifier, content, creation_time, update_time, is_active)
SELECT 'Course TGS-2026066846 - Disclaimer',
       'course_TGS-2026066846_disclaimer',
       '<p>The course fee does <strong>not</strong> cover a Higgsfield subscription.</p><p>Learners who do not have a Higgsfield subscription will use free AI video tools, such as Meta Muse, during the course.</p>',
       NOW(), NOW(), 1
  FROM DUAL
 WHERE @ok
   AND NOT EXISTS (SELECT 1 FROM cms_block WHERE identifier = 'course_TGS-2026066846_disclaimer');

INSERT IGNORE INTO cms_block_store (block_id, store_id)
SELECT block_id, 0 FROM cms_block
 WHERE @ok AND identifier = 'course_TGS-2026066846_disclaimer';
