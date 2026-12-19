-- SG checkout "Funding/Payment Information" labels (user directive 2026-12-19):
--   payment/cheque/title: "WSQ/CASL/SFC (Only for SWDA funded courses)" -> "WSQ/CASL/SFC Funding (Only for SWDA funded courses)"
--   payment/sfec/title:   "SFEC (Only for company sponsored)"          -> "Enhanced SFEC (Only for company sponsored)"
-- SG-guarded (store guard, no PREPARE/EXECUTE). Peer-safe: only replaces the value set by 1874.
-- Idempotent.

SET @sg := (SELECT COUNT(*) FROM core_store WHERE store_id = 1 AND code = 'singapore');

UPDATE core_config_data
   SET value = 'WSQ/CASL/SFC Funding (Only for SWDA funded courses)'
 WHERE @sg = 1 AND path = 'payment/cheque/title'
   AND value = 'WSQ/CASL/SFC (Only for SWDA funded courses)';

UPDATE core_config_data
   SET value = 'Enhanced SFEC (Only for company sponsored)'
 WHERE @sg = 1 AND path = 'payment/sfec/title'
   AND value = 'SFEC (Only for company sponsored)';
