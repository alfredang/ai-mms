-- SG checkout step 3, company-sponsored funded cart (user request 2026-12-19): two sections,
-- Funding Options (WSQ/CASL or IBF-STS Funding) and Payment Options for the Net Fee Payment, where
-- Enhanced SFEC is a payment option (the sfec method, already active on SG and offered only to that
-- cart by MMD_FundedPayment). Its title becomes "Enhanced SFEC" and, when chosen, it says that the
-- Enhanced SFEC form and claim guide follow after registration.
-- SG only; the title is replaced only while it still has its old value (peer-safe). The guard-false
-- branch is a WHERE, so partner sites run two statements that change nothing.

SET @is_sg := IF(@mms_instance = 'SG', 1, 0);

UPDATE `core_config_data`
   SET `value` = 'Enhanced SFEC'
 WHERE @is_sg = 1
   AND `scope` = 'default' AND `scope_id` = 0
   AND `path` = 'payment/sfec/title'
   AND `value` = 'Enhanced SFEC (Only for company sponsored)';

INSERT INTO `core_config_data` (`scope`, `scope_id`, `path`, `value`)
SELECT 'default', 0, 'payment/sfec/customtext',
       'We will send you the Enhanced SFEC form and a guide to claim the Enhanced SFEC after you register.'
  FROM DUAL
 WHERE @is_sg = 1
ON DUPLICATE KEY UPDATE `value` = IF(`value` IS NULL OR `value` = '', VALUES(`value`), `value`);
