-- Enquiries > Learner Support. Reindex Category Flat Data and Catalog URL Rewrites after deployment.
SET @uk := (SELECT attribute_id FROM eav_attribute WHERE entity_type_id=3 AND attribute_code='url_key');
SET @support := (SELECT entity_id FROM catalog_category_entity_varchar WHERE attribute_id=@uk AND store_id=0 AND value='support' LIMIT 1);
SET @sg := (@mms_instance='SG' AND @support IS NOT NULL AND EXISTS (SELECT 1 FROM core_store WHERE code='singapore'));

-- Render via this page's layout without granting CMS-wide template permissions.
INSERT INTO cms_page (title, root_template, identifier, content_heading, content, layout_update_xml, is_active, sort_order, creation_time, update_time)
SELECT 'Certificate Request', 'one_column', 'certificate-request.html', 'Certificate Request',
       '', '<reference name="content"><block type="core/template" name="mmd.certificate.request" template="mmd_courses/certificate-request.phtml" after="-"/></reference>', 1, 0, NOW(), NOW()
FROM dual WHERE @sg AND NOT EXISTS (SELECT 1 FROM cms_page WHERE identifier='certificate-request.html');
INSERT INTO cms_page_store (page_id,store_id)
SELECT p.page_id,s.store_id FROM cms_page p JOIN core_store s ON s.code='singapore'
WHERE @sg AND p.identifier='certificate-request.html'
  AND NOT EXISTS (SELECT 1 FROM cms_page_store ps WHERE ps.page_id=p.page_id AND ps.store_id IN (0,s.store_id));

-- Separate menu URL key so Magento never shadows the CMS page.
SET @existing := (SELECT e.entity_id FROM catalog_category_entity e JOIN catalog_category_entity_varchar v ON v.entity_id=e.entity_id
 WHERE e.parent_id=@support AND v.attribute_id=@uk AND v.store_id=0 AND v.value='certificate-request-form' LIMIT 1);
SET @fresh := (@sg AND @existing IS NULL);
SET @parent_path := (SELECT path FROM catalog_category_entity WHERE entity_id=@support);
SET @pos := (SELECT COALESCE(MAX(position),0)+1 FROM catalog_category_entity WHERE parent_id=@support);
INSERT INTO catalog_category_entity (entity_type_id,attribute_set_id,parent_id,path,position,level,children_count,created_at,updated_at)
SELECT entity_type_id,attribute_set_id,entity_id,'',@pos,level+1,0,NOW(),NOW()
FROM catalog_category_entity WHERE entity_id=@support AND @fresh;
SET @item := IF(@fresh,LAST_INSERT_ID(),@existing);
UPDATE catalog_category_entity SET path=CONCAT(@parent_path,'/',@item) WHERE @fresh AND entity_id=@item;
UPDATE catalog_category_entity SET children_count=children_count+1
 WHERE @fresh AND FIND_IN_SET(entity_id,REPLACE(@parent_path,'/',','));

INSERT INTO catalog_category_entity_varchar (entity_type_id,attribute_id,store_id,entity_id,value)
SELECT 3,attribute_id,0,@item,CASE attribute_code
 WHEN 'name' THEN 'Certificate Request' WHEN 'url_key' THEN 'certificate-request-form'
 WHEN 'display_mode' THEN 'PRODUCTS' WHEN 'umm_cat_target' THEN 'certificate-request.html' END
FROM eav_attribute WHERE @sg AND entity_type_id=3 AND attribute_code IN ('name','url_key','display_mode','umm_cat_target')
ON DUPLICATE KEY UPDATE value=VALUES(value);
INSERT INTO catalog_category_entity_int (entity_type_id,attribute_id,store_id,entity_id,value)
SELECT 3,attribute_id,0,@item,IF(attribute_code IN ('is_active','include_in_menu'),1,0)
FROM eav_attribute WHERE @sg AND entity_type_id=3 AND attribute_code IN ('is_active','include_in_menu','is_anchor','custom_use_parent_settings')
ON DUPLICATE KEY UPDATE value=VALUES(value);
INSERT INTO catalog_category_entity_text (entity_type_id,attribute_id,store_id,entity_id,value)
SELECT 3,attribute_id,0,@item,'<reference name="head"><action method="setRobots"><value>NOINDEX,FOLLOW</value></action></reference>'
FROM eav_attribute WHERE @fresh AND entity_type_id=3 AND attribute_code='custom_layout_update';
