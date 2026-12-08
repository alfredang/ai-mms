-- 1982: GSC "Server error (5xx)" validation (started 2026-11-30, failed 2026-12-05) -
-- retire the disabled C14 AWS Solutions Architect Professional slug.
--
-- WHY: the one URL that failed the re-crawl was
-- /aws-certified-solutions-architect-professional-training.html (crawled 2026-12-01, a
-- deploy day). C14 has been disabled since 2026-05-12 but still owns the slug, so the page
-- is a 404 at best and a 5xx inside a deploy swap. The other five URLs in the bucket are
-- 200 / 301 / intentional 404 now and need no change.
-- Target: the same-name WSQ successor TGS-2025053926
-- (wsq-aws-certified-solutions-architect-professional-training.html, enabled, visible,
-- curl-verified 200 with 0 redirects on prod).
-- Same pattern as 1926. The category-prefixed system rows of product 14 (and the RP rows
-- that point at them) are flattened too, or they stay 301 -> 404.
--
-- SG only (@mms_instance + store guard) -> no-op on MY/GH. Idempotent.

SET @ok := (@mms_instance = 'SG' AND (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore') = 1);
SET @p_uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_key');
SET @p_up := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'url_path');
SET @src := 'aws-certified-solutions-architect-professional-training.html';
SET @dst := 'wsq-aws-certified-solutions-architect-professional-training.html';
SET @idp := CONCAT('gsc404-', MD5(@src));

-- 1. Release the slug from the disabled product (status 2 only; never a live one).
UPDATE catalog_product_entity_varchar v
  JOIN catalog_product_entity p ON p.entity_id = v.entity_id
  JOIN catalog_product_entity_int s ON s.entity_id = p.entity_id AND s.store_id = 0
   AND s.attribute_id = (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 4 AND attribute_code = 'status')
   SET v.value = IF(v.attribute_id = @p_up,
                    'aws-certified-solutions-architect-professional-training-retired.html',
                    'aws-certified-solutions-architect-professional-training-retired')
 WHERE @ok AND TRIM(p.sku) = 'C14' AND s.value = 2 AND v.attribute_id IN (@p_uk, @p_up)
   AND v.value IN ('aws-certified-solutions-architect-professional-training',
                   'aws-certified-solutions-architect-professional-training.html');

-- 2. Replace whatever sits on the dead slug (bare + category-prefixed) with manual 301s.
DELETE FROM core_url_rewrite
 WHERE @ok AND store_id IN (0, 1) AND id_path NOT LIKE 'gsc404-%'
   AND (request_path = @src OR request_path LIKE CONCAT('%/', @src));

INSERT INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options)
SELECT 0, @idp, @src, @dst, 0, 'RP' FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM core_url_rewrite x WHERE x.request_path = @src AND x.store_id = 0);
INSERT INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options)
SELECT 1, @idp, @src, @dst, 0, 'RP' FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM core_url_rewrite x WHERE x.request_path = @src AND x.store_id = 1);

SET @src2 := CONCAT('adult-training-courses/', @src);
SET @idp2 := CONCAT('gsc404-', MD5(@src2));
INSERT INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options)
SELECT 1, @idp2, @src2, @dst, 0, 'RP' FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM core_url_rewrite x WHERE x.request_path = @src2 AND x.store_id = 1);

SET @src3 := CONCAT('computer-programming-and-infocomm-courses/', @src);
SET @idp3 := CONCAT('gsc404-', MD5(@src3));
INSERT INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options)
SELECT 1, @idp3, @src3, @dst, 0, 'RP' FROM DUAL
 WHERE @ok AND NOT EXISTS (SELECT 1 FROM core_url_rewrite x WHERE x.request_path = @src3 AND x.store_id = 1);

-- 3. Flatten RP rows and search redirects that land on the dead slug (any prefix).
UPDATE core_url_rewrite
   SET target_path = @dst, product_id = NULL, category_id = NULL
 WHERE @ok AND store_id IN (0, 1) AND options IN ('R', 'RP') AND request_path <> @dst
   AND (target_path = @src OR target_path LIKE CONCAT('%/', @src))
   AND target_path NOT LIKE CONCAT('%wsq-', @src);

UPDATE catalogsearch_query
   SET redirect = CONCAT('https://www.tertiarycourses.com.sg/', @dst)
 WHERE @ok AND store_id = 1
   AND (redirect = CONCAT('https://www.tertiarycourses.com.sg/', @src)
        OR redirect LIKE CONCAT('https://www.tertiarycourses.com.sg/%/', @src));
