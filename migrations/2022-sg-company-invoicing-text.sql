-- SG checkout "Company Invoicing" instructions (user directive 2026-12-19):
-- drop the WSG/SWDA application-form + TPGateway paragraphs and point companies that
-- want SWDA or IBF funding to the WSQ/CASL or IBF payment option instead.
-- SG-guarded (store guard, no PREPARE/EXECUTE). Peer-safe: only replaces the old text
-- (still carrying the forms.gle link). Idempotent.

SET @sg := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');

UPDATE core_config_data
   SET value = 'We will send an invoice to your company after the registration.\n\nIf your company plans to apply for SWDA or IBF funding, please choose the WSQ/CASL or IBF option.'
 WHERE @sg = 1 AND path = 'payment/invoicing/customtext'
   AND value LIKE '%forms.gle/pJ2WxHZ3fyRbDLVu6%';
