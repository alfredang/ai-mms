-- 2025: SG Funding Eligibility value "Singapore PR PERCENT" -> "Singapore PR" (user request 2026-12-19).
--
-- 20 SG funded courses (templates 235 WSQ-B09 and 280 WSQ-D02) showed the stray label
-- "Singapore PR PERCENT"; every other course already reads "Singapore PR". The price is the
-- option value's own percent (-50), so only the wording changes. The storefront funding map
-- (MMD_SingaporePrice_Helper_Data::getFundingDiscountMap, key "singapore pr") now matches these
-- courses too.
--
-- Two places hold the label, so both change (see 1906):
--   catalog_product_option_type_title   what each course's radio renders today
--   custom_options_group.hash_options   the option template; a later template apply copies from it
--
-- Notes for future editors:
--  * hash_options is PHP-serialized: the replacement carries the s:N: length prefix.
--  * Past orders keep the wording they were placed with (snapshot in sales_flat_order_item).
--  * SG-only; peer-safe and idempotent: only rows still holding the old value change.
--  * Rendered pages are cached in Redis: flush the cache after this reaches a live DB.

SET @is_sg := IF(@mms_instance = 'SG', 1, 0);

UPDATE `catalog_product_option_type_title`
   SET `title` = 'Singapore PR'
 WHERE @is_sg = 1
   AND `title` = 'Singapore PR PERCENT';

UPDATE `custom_options_group`
   SET `hash_options` = REPLACE(`hash_options`, 's:20:"Singapore PR PERCENT"', 's:12:"Singapore PR"')
 WHERE @is_sg = 1
   AND `hash_options` LIKE '%s:20:"Singapore PR PERCENT"%';
