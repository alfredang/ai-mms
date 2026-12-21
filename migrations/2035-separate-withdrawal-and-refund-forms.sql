-- 2035: two forms (user request 2026-12-21): the Withdrawal Form (withdraw from a class, usually with a
-- refund) and the Refund Request form (a refund while the learner stays in the class).
--   * /class-withdrawal.html: new CMS page with the multi-step Withdrawal Form (mmd_refund/form.phtml),
--     the twin of /class-reschedule.html.
--   * /refund-request.html (category 277, landing block refund_landing) becomes the Refund Request form
--     (mmd_refund/refund-form.phtml); category renamed "Refund Request".
--   * Enquiries mega-menu, SSG Support column: new item "Withdrawal Form" -> /class-withdrawal.html
--     (umm_cat_target, like Class Reschedule), placed before Refund Request and Class Reschedule.
--   * Every link that meant "withdraw" now points to class-withdrawal.html: the New Order (Singapore)
--     email's Withdrawal button (plus a Refund Request line) and the FAQ answer.
-- SG only (@mms_instance = 'SG'; the category part also needs the SG 'support' category). Peer-safe: each
-- text change is a REPLACE of the exact old text, so a copy edited since is left alone. Idempotent.
-- After deploy run the "Catalog URL Rewrites" + "Category Flat Data" indexers (as migration 326).

-- ---- /class-withdrawal.html ----
INSERT INTO cms_page (title, root_template, identifier, content_heading, content, is_active, sort_order, creation_time, update_time)
SELECT 'Withdrawal Form', 'one_column', 'class-withdrawal.html', 'Withdrawal Form',
       '<div style="max-width:760px;margin:0 auto;color:#0f172a;line-height:1.6"><p style="color:#475569;font-size:16px;margin:0 0 6px">Withdrawing from a class? Please review our <a href="{{store url=''''}}cancellation-policy.html" style="color:#0d9488;font-weight:600">Course Cancellation &amp; Refund Policy</a>, then complete the form below. We take you off the class and send your refund request to our Finance and Operations teams, who will reply within 7 working days. Staying in the class and need a refund only? Use the <a href="{{store url=''''}}refund-request.html" style="color:#0d9488;font-weight:600">Refund Request form</a>.</p></div>{{block type="core/template" template="mmd_refund/form.phtml"}}',
       1, 0, NOW(), NOW()
  FROM dual
 WHERE @mms_instance = 'SG'
   AND NOT EXISTS (SELECT 1 FROM (SELECT page_id FROM cms_page WHERE identifier = 'class-withdrawal.html') t);
INSERT INTO cms_page_store (page_id, store_id)
SELECT p.page_id, 0 FROM cms_page p
 WHERE @mms_instance = 'SG' AND p.identifier = 'class-withdrawal.html'
   AND NOT EXISTS (SELECT 1 FROM cms_page_store s WHERE s.page_id = p.page_id);

-- ---- /refund-request.html becomes the Refund Request form ----
UPDATE cms_block
   SET content = '<div style="max-width:760px;margin:0 auto;color:#0f172a;line-height:1.6"><h2 style="font-size:26px;font-weight:800;margin:0 0 10px">Refund Request</h2><p style="color:#475569;font-size:16px;margin:0 0 6px">Staying in the class but need money back, for example after paying twice? Complete the form below. Your request goes to our Finance and Operations teams, who will reply within 7 working days. Withdrawing from the class? Use the <a href="{{store url=''''}}class-withdrawal.html" style="color:#0d9488;font-weight:600">Withdrawal Form</a> instead.</p></div>{{block type="core/template" template="mmd_refund/refund-form.phtml"}}',
       title = 'Refund Request Landing', update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'refund_landing' AND content LIKE '%mmd_refund/form.phtml%';

SET @a_uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'url_key');
SET @a_nm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'name');
SET @a_dm := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'display_mode');
SET @a_tg := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'umm_cat_target');
SET @a_ia := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'is_active');
SET @a_an := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'is_anchor');
SET @a_im := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'include_in_menu');
SET @a_cu := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id = 3 AND attribute_code = 'custom_use_parent_settings');

SET @refund_cat := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'refund-request' LIMIT 1);
SET @resch_cat  := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'class-reschedule-request' LIMIT 1);
SET @p_support  := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'support' LIMIT 1);
SET @support_path := (SELECT path FROM catalog_category_entity WHERE entity_id = @p_support);
SET @sg := IF(@mms_instance = 'SG' AND @p_support IS NOT NULL AND @refund_cat IS NOT NULL, 1, 0);

UPDATE catalog_category_entity_varchar SET value = 'Refund Request'
 WHERE @sg = 1 AND entity_id = @refund_cat AND attribute_id = @a_nm AND store_id = 0 AND value = 'Withdrawal Form';

-- ---- menu item "Withdrawal Form" -> /class-withdrawal.html ----
SET @wd_pre := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id = @a_uk AND store_id = 0 AND value = 'class-withdrawal-form' LIMIT 1);
SET @wd_pos := (SELECT position FROM catalog_category_entity WHERE entity_id = @refund_cat);
SET @fresh_wd := IF(@wd_pre IS NULL AND @sg = 1, 1, 0);
UPDATE catalog_category_entity SET position = position + 1
 WHERE @fresh_wd = 1 AND parent_id = @p_support AND position >= @wd_pos;
INSERT INTO catalog_category_entity (entity_type_id, attribute_set_id, parent_id, path, position, level, children_count, created_at, updated_at)
SELECT 3, 3, @p_support, '', @wd_pos, 4, 0, NOW(), NOW() FROM dual WHERE @fresh_wd = 1;
SET @wd_id := IF(@fresh_wd = 1, LAST_INSERT_ID(), @wd_pre);
UPDATE catalog_category_entity SET path = CONCAT(@support_path, '/', @wd_id) WHERE @fresh_wd = 1 AND entity_id = @wd_id;
UPDATE catalog_category_entity SET children_count = children_count + 1
 WHERE @fresh_wd = 1 AND FIND_IN_SET(entity_id, REPLACE(@support_path, '/', ','));
INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_nm, 0, @wd_id, 'Withdrawal Form' FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_uk, 0, @wd_id, 'class-withdrawal-form' FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_dm, 0, @wd_id, 'PRODUCTS' FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_varchar (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_tg, 0, @wd_id, '/class-withdrawal.html' FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_ia, 0, @wd_id, 1 FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_an, 0, @wd_id, 0 FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_im, 0, @wd_id, 1 FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);
INSERT INTO catalog_category_entity_int (entity_type_id, attribute_id, store_id, entity_id, value) SELECT 3, @a_cu, 0, @wd_id, 0 FROM dual WHERE @sg = 1 AND @wd_id IS NOT NULL ON DUPLICATE KEY UPDATE value = VALUES(value);

-- ---- New Order (Singapore) email: Withdrawal button -> class-withdrawal.html, plus the Refund Request line ----
UPDATE core_email_template
   SET template_text = REPLACE(template_text,
       '<a href="https://www.tertiarycourses.com.sg/refund-request.html" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open the Withdrawal form</a></td></tr></table>',
       '<a href="https://www.tertiarycourses.com.sg/class-withdrawal.html" style="display:inline-block;padding:10px 22px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;border-radius:6px;">Open the Withdrawal form</a></td></tr></table>\n<p style="margin:12px 0 0;">Staying in the class but need a refund, for example after paying twice? Submit the <a href="https://www.tertiarycourses.com.sg/refund-request.html" style="color:#0B4F9C;font-weight:bold;text-decoration:none;">Refund Request form</a>.</p>'),
       modified_at = NOW()
 WHERE @mms_instance = 'SG' AND template_code = 'New Order (Singapore)'
   AND template_text LIKE '%tertiarycourses.com.sg/refund-request.html" style="display:inline-block%';

-- ---- FAQ ----
UPDATE cms_page
   SET content = REPLACE(content,
       'To request a refund, submit our <a href="{{store direct_url=''refund-request.html''}}">Refund Request form</a>.',
       'To withdraw from a class, submit our <a href="{{store direct_url=''class-withdrawal.html''}}">Withdrawal Form</a>; to request a refund while staying in the class, submit our <a href="{{store direct_url=''refund-request.html''}}">Refund Request form</a>.'),
       update_time = NOW()
 WHERE @mms_instance = 'SG' AND identifier = 'faq.html'
   AND content LIKE '%To request a refund, submit our <a href="{{store direct_url=''refund-request.html''}}">Refund Request form</a>.%';
