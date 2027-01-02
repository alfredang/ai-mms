-- 2060: TGS-2026066850 "CASL - Setup One Person Company with Autonomous AI Agents" is taught
-- in LahLah OPC (owner request 2 Jan 2027). Two places, Mac and Windows:
--   1. prerequisite     -> "Minimum Software/Hardware Requirement": names LahLah OPC with
--                          both download links. Changes only the two old sentences.
--   2. software_downloads -> the class page's Software Download card. Same entry as the TMS.
--                          A list staff already saved is kept.
-- The links serve the newest release; the version named is the one current on 2 Jan 2027.
-- SG-ONLY (partner sites have no TGS- courses). Idempotent.

SET @e  := (SELECT entity_id FROM catalog_product_entity WHERE TRIM(sku) = 'TGS-2026066850' LIMIT 1);
SET @sg := (IFNULL(@mms_instance, 'SG') = 'SG');
SET @base := 'https://github.com/alfredang/lahlahopc/releases/latest/download/';

-- 1. Minimum Software/Hardware Requirement
SET @a_pre := (SELECT attribute_id FROM eav_attribute WHERE attribute_code = 'prerequisite' AND entity_type_id = 4 LIMIT 1);
UPDATE catalog_product_entity_text t
   SET t.value = REPLACE(REPLACE(t.value,
     'Latest web browser (Google Chrome or Microsoft Edge) with internet access.',
     CONCAT('Latest web browser (Google Chrome or Microsoft Edge) with internet access, and LahLah OPC 4.34.0 (free): ',
            '<a href="', @base, 'LahLah-OPC-Setup.exe">download for Windows</a> or ',
            '<a href="', @base, 'LahLah-OPC.dmg">download for Mac</a>.')),
     'Windows or Mac Laptops',
     'Windows 10 or 11 laptop, or a Mac with macOS 13 or newer')
 WHERE @sg AND t.entity_id = @e AND t.attribute_id = @a_pre AND t.store_id = 0
   AND LOCATE('LahLah OPC', t.value) = 0;

-- 2. Software Download
INSERT INTO course_courseware (product_id, software_downloads)
SELECT @e, CONCAT(
    '[{"name":"LahLah OPC (One Person Company)","website":"https://github.com/alfredang/lahlahopc","installers":[',
    '{"platform":"Windows 10 or 11","url":"', @base, 'LahLah-OPC-Setup.exe","note":"Version 4.34.0 (1 Jan 2027); updates itself. Run the file. If SmartScreen warns you, click More info, then Run anyway."},',
    '{"platform":"Mac (macOS 13 or newer)","url":"', @base, 'LahLah-OPC.dmg","note":"Version 4.34.0 (1 Jan 2027); updates itself. Open the file and drag LahLah OPC into Applications."}',
    ']}]')
  FROM DUAL WHERE @sg AND @e IS NOT NULL
ON DUPLICATE KEY UPDATE software_downloads = COALESCE(software_downloads, VALUES(software_downloads));
