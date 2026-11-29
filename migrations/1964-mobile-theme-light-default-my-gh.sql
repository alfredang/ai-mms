-- Native apps (TC LMS MY / GH): Light is the default appearance on the partner
-- sites (user rule 2026-11-30), as it already is for the admin dashboard
-- (commit e97a3b270). SG keeps System.
--
-- 1. The column default becomes 'light' on MY / GH, so a row created by an
--    avatar or employment-status save (no theme sent) starts Light.
-- 2. Rows holding 'system' become 'light'. The apps send the picker's value on
--    every profile save, and it showed System by default, so a stored 'system'
--    is not a deliberate choice. Dark is kept. Anyone can pick System again from
--    Account > Appearance.
-- An account with no row gets Light from MMD_MobileApi_Helper_Data::defaultTheme().
-- Idempotent; a no-op on SG.

SET @partner = IF(@mms_instance IN ('MY', 'GH'), 1, 0);

SET @sql = IF(@partner = 1,
    'ALTER TABLE `mmd_mobile_profile` ALTER COLUMN `theme` SET DEFAULT ''light''',
    'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE `mmd_mobile_profile` SET `theme` = 'light', `updated_at` = UTC_TIMESTAMP()
 WHERE @partner = 1 AND `theme` = 'system';
