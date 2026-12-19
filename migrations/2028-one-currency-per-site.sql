-- One currency per site (user request 2026-12-20): SG = SGD, MY = MYR, GH = GHS.
-- Every site is a standalone store, so the header currency switcher has nothing to
-- switch to. directory/currency.phtml hides it when only one currency is allowed.
--
-- Partner-safe: no country codes. At every scope (default / website / store) the
-- allowed list becomes that scope's own default display currency, so each DB keeps
-- its own currency (SG default SGD, MY website 2 MYR, GH default + website 3 +
-- store 3 GHS). Idempotent: rows already equal are not touched.
UPDATE core_config_data a
JOIN core_config_data d
  ON d.path = 'currency/options/default'
 AND d.scope = a.scope
 AND d.scope_id = a.scope_id
SET a.value = d.value
WHERE a.path = 'currency/options/allow'
  AND a.value <> d.value;
