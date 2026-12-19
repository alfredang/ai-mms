-- SG checkout "Company Invoicing" note (user directive 2026-12-19): the invoice goes
-- to the company contact for the nett fee after SWDA funding or Enhanced SFEC.
-- SG-guarded (store guard, no PREPARE/EXECUTE). Peer-safe: only replaces the text
-- migration 2022 wrote. Idempotent.

SET @sg := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');

UPDATE core_config_data
   SET value = 'We will send an invoice to your company contact for the nett fee payment after SWDA funding or Enhanced SFEC.\n\nIf your company plans to apply for SWDA or IBF funding, please choose the WSQ/CASL or IBF option.'
 WHERE @sg = 1 AND path = 'payment/invoicing/customtext'
   AND value = 'We will send an invoice to your company after the registration.\n\nIf your company plans to apply for SWDA or IBF funding, please choose the WSQ/CASL or IBF option.';
