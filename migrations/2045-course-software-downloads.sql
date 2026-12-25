-- 2045: Software Download on the class page (after WhatsApp Group), for learner, trainer and
-- developer. course_courseware.software_downloads holds the software a course uses as JSON:
-- [{name, website, installers: [{platform, url, note}]}] (MMD_Courses_Helper_Software; the same
-- shape as course.software_downloads in ai-lms-tms). Edited in Edit Course > Lesson Details >
-- Course Settings.
--
-- Then the software of the video courses, WSQ and non-WSQ: LahLah Video (Mac and Windows) on all
-- of them, and LahLah Drama too on the courses whose labs make a micro drama. The title must also
-- match, because a partner site can hold another course under the same C code. A course that
-- already has a list keeps it. Safe to re-run; the no-op branch is 'DO 0'.

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_courseware'
             AND COLUMN_NAME = 'software_downloads');
SET @sql := IF(@c = 0,
    'ALTER TABLE course_courseware ADD COLUMN software_downloads TEXT NULL AFTER practice_exam_url',
    'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @base := 'https://github.com/alfredang/LahLahVideo/releases/latest/download/';
SET @video := CONCAT(
    '{"name":"LahLah Video","website":"https://github.com/alfredang/LahLahVideo","installers":[',
    '{"platform":"Mac, M1 or newer","url":"', @base, 'LahLahVideo_aarch64.dmg","note":"Open it and drag LahLah Video into Applications"},',
    '{"platform":"Mac, Intel","url":"', @base, 'LahLahVideo_x64.dmg","note":"Open it and drag LahLah Video into Applications"},',
    '{"platform":"Windows 10 or 11","url":"', @base, 'LahLahVideo_x64-setup.exe","note":"Run it. If Windows asks, click More info, then Run anyway"}',
    ']}');
SET @base := 'https://github.com/alfredang/LahLahDrama/releases/latest/download/';
SET @mac := 'Open it and drag LahLah Drama into Applications. The first time, go to System Settings, Privacy & Security, and click Open Anyway';
SET @drama := CONCAT(
    '{"name":"LahLah Drama","website":"https://github.com/alfredang/LahLahDrama","installers":[',
    '{"platform":"Mac, M1 or newer","url":"', @base, 'LahLahDrama_aarch64.dmg","note":"', @mac, '"},',
    '{"platform":"Mac, Intel","url":"', @base, 'LahLahDrama_x64.dmg","note":"', @mac, '"},',
    '{"platform":"Windows 10 or 11","url":"', @base, 'LahLahDrama_x64-setup.exe","note":"Run it. If Windows asks, click More info, then Run anyway"}',
    ']}');

INSERT INTO course_courseware (product_id, software_downloads)
SELECT p.entity_id,
       IF(p.sku IN ('TGS-2026066846', 'TGS-2023036088', 'C436'), CONCAT('[', @video, ',', @drama, ']'), CONCAT('[', @video, ']'))
  FROM catalog_product_entity p
  JOIN eav_attribute a ON a.entity_type_id = p.entity_type_id AND a.attribute_code = 'name'
  JOIN catalog_product_entity_varchar n
    ON n.entity_id = p.entity_id AND n.attribute_id = a.attribute_id AND n.store_id = 0
 WHERE (p.sku IN ('C436', 'C1373', 'TGS-2023036088', 'TGS-2024043855', 'TGS-2020505925') AND n.value LIKE '%Video%')
    OR (p.sku = 'TGS-2026066846' AND n.value LIKE '%Micro Drama%')
    OR (p.sku IN ('C387', 'TGS-2026064536') AND n.value LIKE '%Premiere Pro%')
    OR (p.sku IN ('C163', 'TGS-2026065048') AND n.value LIKE '%After Effects%')
ON DUPLICATE KEY UPDATE software_downloads = COALESCE(software_downloads, VALUES(software_downloads));
