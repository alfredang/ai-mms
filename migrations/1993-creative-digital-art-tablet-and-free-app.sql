-- 1993: TGS-2023037829 "WSQ - Creative Digital Art and Design" is taught on a tablet
-- (owner request 11 Dec 2026). The labs run in Sketchbook Studio, our free app for
-- iPad and Android; learners bring their own iPad or Android tablet. Source of truth:
-- github.com/tertiarycourses/TGS-2023037829-Creative-Digital-Art-and-Design (v9.0).
--
--   1. prerequisite      -> "Minimum Software/Hardware Requirement" section: Adobe
--                           Photoshop/Illustrator + laptop replaced by Sketchbook Studio
--                           (App Store + Google Play) + own tablet. Splices only the span
--                           up to the next <h2>, and only while it still lists Photoshop.
--   2. additional_note   -> "bring your own laptop" replaced, only while unchanged.
--   3. short_description -> one closing paragraph on the app and the tablet, only if
--                           Sketchbook Studio is not mentioned yet.
--
-- SG-ONLY (partner sites have no TGS- courses). Idempotent. Post-apply: flat product
-- reindex + cache flush.

SET @e  := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2023037829' LIMIT 1);
SET @sg := (IFNULL(@mms_instance, 'SG') = 'SG');

-- 1. Minimum Software/Hardware Requirement
SET @a_pre := (SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'prerequisite' AND entity_type_id = 4 LIMIT 1);
SET @s_sec := '<h2>Minimum Software/Hardware Requirement</h2>';
SET @s_nxt := '<h2>About Progressive Wage Model (PWM)</h2>';
SET @s_new := CONCAT(
  '<h2>Minimum Software/Hardware Requirement</h2>\n',
  '<p><strong>Software:</strong></p>\n',
  '<p>We provide our drawing app, Sketchbook Studio, free for iPad and Android tablets. Please install it before class:</p>\n',
  '<ul>\n',
  '<li><a href="https://apps.apple.com/us/app/sketchbook-studio/id6782660312" target="_blank">Sketchbook Studio for iPad</a> &ndash; free on the App Store</li>\n',
  '<li><a href="https://play.google.com/store/apps/details?id=com.tertiaryinfotech.sketchbookstudioapp" target="_blank">Sketchbook Studio for Android</a> &ndash; free on Google Play</li>\n',
  '</ul>\n',
  '<p>Learners who already own Procreate on iPad may use it instead.</p>\n',
  '<p><strong>Hardware:</strong> Please bring your own iPad or Android tablet (tablets are not provided). An Apple Pencil or Android stylus is recommended for pressure-sensitive strokes; a finger also works.</p>\n'
);
UPDATE catalog_product_entity_text t
   SET t.value = CONCAT(LEFT(t.value, LOCATE(@s_sec, t.value) - 1), @s_new, SUBSTRING(t.value, LOCATE(@s_nxt, t.value)))
 WHERE @sg AND t.entity_id = @e AND t.attribute_id = @a_pre AND t.store_id = 0
   AND LOCATE(@s_sec, t.value) > 0
   AND LOCATE(@s_nxt, t.value) > LOCATE(@s_sec, t.value)
   AND LOCATE('Adobe Photoshop</a>', t.value) BETWEEN LOCATE(@s_sec, t.value) AND LOCATE(@s_nxt, t.value);

-- 2. Additional Note (rendered with nl2br next to Post-Course Support)
SET @a_note := (SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'additional_note' AND entity_type_id = 4 LIMIT 1);
UPDATE catalog_product_entity_text t
   SET t.value = CONCAT(
     'Please bring your own iPad or Android tablet for the hands-on labs. Tablets are not provided.\n',
     'We provide our drawing app, Sketchbook Studio, free on the <a href="https://apps.apple.com/us/app/sketchbook-studio/id6782660312" target="_blank">App Store</a> (iPad) and <a href="https://play.google.com/store/apps/details?id=com.tertiaryinfotech.sketchbookstudioapp" target="_blank">Google Play</a> (Android). Please install it before class.\n',
     'An Apple Pencil or Android stylus is recommended; a finger also works.')
 WHERE @sg AND t.entity_id = @e AND t.attribute_id = @a_note AND t.store_id = 0
   AND t.value = 'Please bring your own laptop for hands-on training. If you don''t have laptop, we can provide spare laptop for training use.';

-- 3. Course overview (short_description)
SET @a_sd := (SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'short_description' AND entity_type_id = 4 LIMIT 1);
UPDATE catalog_product_entity_text t
   SET t.value = CONCAT(TRIM(TRAILING '\n' FROM t.value), '\n',
     '<p>All hands-on labs are done on a tablet. We provide our drawing app, <strong>Sketchbook Studio</strong>, free for iPad and Android, so please bring your own <strong>iPad or Android tablet</strong> to class.</p>')
 WHERE @sg AND t.entity_id = @e AND t.attribute_id = @a_sd AND t.store_id = 0
   AND LOCATE('Sketchbook Studio', t.value) = 0;
