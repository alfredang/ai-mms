-- 2057: Certificate Request form, /certificate/request/ (MMD_Certificate; user request 2026-12-29).
--   * mmd_certificate_request: one row per form. Structure only, so it runs on every site (the page is SG only).
--     state: new | waiting (class not ended) | failed (LMS not reached, tried again hourly) | lms (the LMS has it)
--            | sent | review (left for the Operations team, reason in `reason`). No NRIC and no phone number.
--   * SG: "Certificate Request" in the Enquiries mega-menu, Learner Support column, after Download SWDA SOA (a
--     category with umm_cat_target, like Class Withdrawal Form in 2035; NOINDEX,FOLLOW on its own URL, as 2049).
--   * SG: the same link in the footer's Learner Support list, before How to Download SWDA SOA.
--   * SG: replaces the certificate-links page of 2050/2051/2053 (user decision 2027-01-01): its menu item now opens
--     this form, its page is unpublished (kept, not deleted) and /certificate-request.html redirects here.
-- Idempotent. After deploy: "Catalog URL Rewrites" + "Category Flat Data" indexers + cache flush.

CREATE TABLE IF NOT EXISTS `mmd_certificate_request` (
  `request_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `store_code` VARCHAR(32) NOT NULL DEFAULT '',
  `name` VARCHAR(200) NOT NULL,
  `email` VARCHAR(200) NOT NULL,
  `course` VARCHAR(255) NOT NULL,
  `course_code` VARCHAR(64) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `state` VARCHAR(16) NOT NULL DEFAULT 'new',
  `reason` VARCHAR(500) NOT NULL DEFAULT '',
  `run_id` INT UNSIGNED NULL,
  `lms_request_id` VARCHAR(64) NOT NULL DEFAULT '',
  `attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `claimed_at` DATETIME NULL,
  `alerted_reason` VARCHAR(500) NOT NULL DEFAULT '',
  `ip` VARCHAR(64) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`request_id`),
  KEY `IDX_CERT_REQUEST_STATE` (`state`, `created_at`),
  KEY `IDX_CERT_REQUEST_EMAIL` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;

-- ---- SG menu item ----
SET @a_uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'url_key');
SET @a_nm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'name');
SET @a_dm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'display_mode');
SET @a_tg := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'umm_cat_target');
SET @a_lu := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'custom_layout_update');
SET @a_ia := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'is_active');
SET @a_an := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'is_anchor');
SET @a_im := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'include_in_menu');
SET @a_cu := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'custom_use_parent_settings');
SET @p_support := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'support' LIMIT 1);
SET @soa_cat   := (SELECT v.entity_id FROM catalog_category_entity_varchar v JOIN catalog_category_entity e ON e.entity_id = v.entity_id AND e.parent_id = @p_support
                    WHERE v.attribute_id = @a_uk AND v.store_id = 0 AND v.value = 'download-ssg-soa' LIMIT 1);
SET @had := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'certificate-request-form' LIMIT 1);
SET @fresh := IF(@mms_instance = 'SG' AND @p_support IS NOT NULL AND @soa_cat IS NOT NULL AND @had IS NULL, 1, 0);
SET @path := (SELECT path FROM catalog_category_entity WHERE entity_id = @p_support);
SET @pos  := (SELECT position + 1 FROM catalog_category_entity WHERE entity_id = @soa_cat);

UPDATE catalog_category_entity SET position = position + 1
 WHERE @fresh = 1 AND parent_id = @p_support AND position >= @pos;
INSERT INTO catalog_category_entity (entity_type_id, attribute_set_id, parent_id, path, position, level, children_count, created_at, updated_at)
SELECT 3, 3, @p_support, '', @pos, 4, 0, NOW(), NOW() FROM dual WHERE @fresh = 1;
SET @id := IF(@fresh = 1, LAST_INSERT_ID(), NULL);
UPDATE catalog_category_entity SET path = CONCAT(@path, '/', @id) WHERE @fresh = 1 AND entity_id = @id;
UPDATE catalog_category_entity SET children_count = children_count + 1
 WHERE @fresh = 1 AND FIND_IN_SET(entity_id, REPLACE(@path, '/', ','));
INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, x.a, 0, @id, x.v FROM (
  SELECT @a_nm AS a, 'Certificate Request' AS v UNION ALL SELECT @a_uk, 'certificate-request-form'
  UNION ALL SELECT @a_dm, 'PRODUCTS' UNION ALL SELECT @a_tg, 'certificate/request/') x
 WHERE @fresh = 1 AND x.a IS NOT NULL;
INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, x.a, 0, @id, x.v FROM (
  SELECT @a_ia AS a, 1 AS v UNION ALL SELECT @a_an, 0 UNION ALL SELECT @a_im, 1 UNION ALL SELECT @a_cu, 0) x
 WHERE @fresh = 1 AND x.a IS NOT NULL;
INSERT INTO catalog_category_entity_text (entity_type_id, attribute_id, store_id, entity_id, value)
SELECT 3, @a_lu, 0, @id, '<reference name="head"><action method="setRobots"><value>NOINDEX,FOLLOW</value></action></reference>'
  FROM dual WHERE @fresh = 1 AND @a_lu IS NOT NULL;

-- ---- SG footer, Learner Support ----
SET @before := '<li><a href="{{store url=''''}}how-to-download-swda-soa.html"';
UPDATE cms_block
   SET content = REPLACE(content, @before, CONCAT('<li><a href="{{store url=''''}}certificate/request/" title="Certificate Request Form">Certificate Request Form</a></li>\r\n', @before)),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'block_footer_row2_column5'
   AND block_id IN (SELECT block_id FROM cms_block_store)
   AND LOCATE(@before, content) > 0 AND content NOT LIKE '%certificate/request/%';

-- ---- SG: the page this form replaces ----
SET @old_page := 'certificate-request.html';
UPDATE catalog_category_entity_varchar SET value = 'certificate/request/'
 WHERE @mms_instance = 'SG' AND attribute_id = @a_tg AND entity_id = @had AND value = @old_page;
UPDATE cms_page SET is_active = 0, update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = @old_page AND is_active = 1;
INSERT IGNORE INTO core_url_rewrite (store_id, id_path, request_path, target_path, is_system, options, description)
SELECT store_id, CONCAT('manual-301-', MD5(@old_page), '-', store_id), @old_page, 'certificate/request/', 0, 'RP',
       '2057: certificate-links page replaced by the Certificate Request form'
  FROM core_store WHERE @mms_instance = 'SG' AND code = 'singapore';
