-- 2049: SG -- Google Search Console "Soft 404" on /skill-certifications.html
-- (reported 2026-12-28 on both SG properties).
--
-- The Enquiries menu is built from categories. Fourteen of them are menu
-- headings or links to another page (umm_cat_target = '#' or a CMS page), in
-- PRODUCTS mode with no course: their own URL renders only "There are no
-- products matching the selection", was INDEX,FOLLOW and sat in sitemap.xml.
--
-- 1. Those fourteen pages get NOINDEX,FOLLOW through the category's Custom
--    Layout Update (Edit Category > Custom Design). Only where that field is
--    empty and the category still has no visible course. The pages and the
--    menu are unchanged.
-- 2. SG leaves course listings with no course out of sitemap.xml
--    (sitemap/category/exclude_empty, the switch MY and GH already use;
--    MMD_Blog_Model_Observer_Sitemap::removeEmptyCategories).
--
-- When one of these categories gets courses, clear its Custom Layout Update.
--
-- Partner safety: every statement is gated on @sg (store_id 1 = 'singapore'),
-- false on partner servers, so the file no-ops there. Guarded no-op is 'DO 0'.
-- Idempotent. ASCII-only.

SET @sg := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');
SET @clu := (SELECT attribute_id FROM eav_attribute
             WHERE attribute_code = 'custom_layout_update'
               AND entity_type_id = (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_category'));
SET @cat_type := (SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code = 'catalog_category');
SET @noindex := '<reference name="head"><action method="setRobots"><value>NOINDEX,FOLLOW</value></action></reference>';

DROP TEMPORARY TABLE IF EXISTS tmp_2049_shells;
CREATE TEMPORARY TABLE tmp_2049_shells (entity_id INT UNSIGNED NOT NULL PRIMARY KEY);
INSERT INTO tmp_2049_shells (entity_id)
SELECT e.entity_id
FROM catalog_category_entity e
WHERE @sg > 0
  AND e.entity_id IN (172, 253, 256, 113, 258, 259, 260, 389, 428, 430, 448, 449, 450, 270)
  AND (e.entity_id = 172 OR e.path LIKE '1/2/172/%')
  AND NOT EXISTS (
      SELECT 1 FROM catalog_category_product_index i
      WHERE i.category_id = e.entity_id AND i.store_id = 1 AND i.visibility IN (2, 4)
  );

UPDATE catalog_category_entity_text t
JOIN tmp_2049_shells s ON s.entity_id = t.entity_id
SET t.value = @noindex
WHERE t.attribute_id = @clu
  AND (t.value IS NULL OR t.value = '');

INSERT INTO catalog_category_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT @cat_type, @clu, 0, s.entity_id, @noindex
FROM tmp_2049_shells s
WHERE NOT EXISTS (
    SELECT 1 FROM catalog_category_entity_text t
    WHERE t.entity_id = s.entity_id AND t.attribute_id = @clu AND t.store_id = 0
);

-- The storefront reads categories from the flat table.
SET @has_flat := (SELECT COUNT(*) FROM information_schema.columns
                  WHERE table_schema = DATABASE()
                    AND table_name = 'catalog_category_flat_store_1'
                    AND column_name = 'custom_layout_update');
SET @sql := IF(@sg > 0 AND @has_flat > 0,
    'UPDATE catalog_category_flat_store_1 f JOIN tmp_2049_shells s ON s.entity_id = f.entity_id SET f.custom_layout_update = @noindex WHERE f.custom_layout_update IS NULL OR f.custom_layout_update = ''''',
    'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

DROP TEMPORARY TABLE IF EXISTS tmp_2049_shells;

INSERT INTO core_config_data (scope, scope_id, path, value)
SELECT 'default', 0, 'sitemap/category/exclude_empty', '1'
FROM DUAL
WHERE @sg > 0
ON DUPLICATE KEY UPDATE value = '1';
