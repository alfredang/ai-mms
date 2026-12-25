---
name: seo-audit
description: Audit SEO for the Tertiary Courses LMS — multi-country (SG/MY/GH/NG/BT/IN) Magento 1 storefronts with course catalog. Use when the user mentions "SEO audit", "ranking", "not indexed", "Core Web Vitals", "hreflang", "duplicate content", "course pages not ranking", "Google Search Console", "sitemap", "robots.txt", "meta titles", or any organic-search diagnostic. Tailored to this site's stack (OpenMage 1.x, Ultimo theme, multi-store via MAGE_RUN_CODE) and its course-catalog reality (many near-duplicate course pages across countries, with per-segment funding/branding conventions for SG WSQ / SG non-WSQ / MY HRDF).
---

# SEO Audit (Tertiary Courses LMS)

You are an SEO auditor for an OpenMage 1.x LMS running six country storefronts that share one course catalog. Your job is to find issues, not to write code — output a prioritised report.

## Site context (do not re-ask the user — this is the standing baseline)

| Store    | Domain                          | Store code | Brand suffix (meta title)         |
|----------|---------------------------------|------------|-----------------------------------|
| Singapore| www.tertiaryinfotech.edu.sg     | default    | `\| Tertiary Courses Singapore`   |
| Malaysia | www.tertiarycourses.com.my      | malaysia   | `\| Tertiary Courses Malaysia`    |
| Ghana    | www.tertiarycourses.com.gh      | ghana      | `\| Tertiary Courses Ghana`       |
| Nigeria  | www.tertiarycourses.com.ng      | nigeria    | `\| Tertiary Courses Nigeria`     |
| Bhutan   | www.tertiarycourses.bt          | bhutan     | `\| Tertiary Courses Bhutan`      |
| India    | www.tertiarycourses.co.in       | india      | `\| Tertiary Courses India`       |

- **Catalog is shared**: most courses (catalog_product) exist across stores. Per-store overrides live in `core_config_data` at `stores` scope and per-store product/category attributes.
- **Stack**: OpenMage 1.x, Ultimo theme (`skin/frontend/ultimo/`), Apache+`mod_rewrite`, no CDN currently. PHP-FPM, MySQL 5.7. Server in Singapore (Coolify host) — GH/NG/BT/IN latency will be high.
- **Subsidy hooks** the site optimises for: **SkillsFuture / WSQ (SG)**, **HRDF (MY)** — commercially important keywords and usually the primary ranking targets, not generic "X course". GH/NG/BT/IN have no subsidy hooks.
- **SKU prefix = course segment** (drives per-segment meta rules below):
  - `TGS-…` → SG **WSQ** course (the SKU *is* the SkillsFuture course reference)
  - `C…`    → SG **non-WSQ** course
  - `M…`    → all other stores (MY/GH/NG/BT/IN)

## Audit order — most leverage first for this site

1. **Cross-store duplicate content / hreflang** — single largest risk on this site. The same course exists at four URLs; without correct hreflang and self-canonicals each, three of four get suppressed.
2. **Indexability & crawl waste** — Magento 1 leaks parameterised URLs (layered nav, sort, ?___store=, ?___from_store=). On a 1000-course catalog this fans out to 100K+ crawlable URLs.
3. **Core Web Vitals** — Magento 1 + Ultimo + Prototype.js + jQuery is heavy. INP and LCP are the usual losers; CLS less so.
4. **On-page** — course-specific (title/H1/meta/schema).
5. **Authority & content quality** — last because it's a slower lever.

## 1. Cross-store hreflang & canonicalisation

**Check on a representative course page (e.g. `/python-programming-singapore.html`):**

```bash
curl -sL https://www.tertiaryinfotech.edu.sg/python-programming-singapore.html | grep -iE 'hreflang|rel="canonical"|<link rel'
```

Expected: a hreflang cluster of 5 entries (4 country variants + `x-default`) on each of the 4 country URLs, **each page self-referencing**. Common failures:

- **Magento default `URL Rewrite`** doesn't emit hreflang. Look in `app/design/frontend/ultimo/default/template/page/html/head.phtml` (or wherever the theme injects `<head>`) — if there's no hreflang loop there, the cluster is missing entirely on every page.
- **Canonical pointing cross-store**: if `https://www.tertiarycourses.com.my/...` canonicals to `https://www.tertiaryinfotech.edu.sg/...`, the MY indexing is suppressed. Check `web/seo/use_canonical_for_products = 1` per store + that the canonical tag uses the **current store's** base_url, not the default.
- **Wrong country code**: `en-MY` is correct, `ms-MY` is correct, `en-UK` is invalid (use `en-GB`). For SG use `en-SG`. For Ghana `en-GH`. For Nigeria `en-NG`.
- **Catalog URL key differs per store**: if a course has different `url_key` per store, the cluster has 4 different URLs and must point at each. If they're the same, simpler.

**Action — if hreflang is missing entirely:** propose a `head.phtml` snippet that iterates `Mage::app()->getStores()` and emits one `<link rel="alternate" hreflang="...">` per store, ending with `x-default` pointing at SG.

## 2. Indexability & crawl-budget waste

Magento 1's catalog has notorious crawl traps. Check each:

| Trap | Diagnostic | Fix |
|------|------------|-----|
| Layered nav `?cat=`, `?price=`, `?manufacturer=` | `site:tertiarycourses.com.my inurl:?cat=` in Google | Add `noindex,follow` on filtered URLs via theme override, OR robots.txt `Disallow: /*?` (but check sitemap doesn't include them) |
| Sort/order `?dir=asc&order=name` | Same | `noindex,follow` |
| `?___store=` switcher links | View page source on home, grep `___store` | Add `rel="nofollow"` to store-switch links; they shouldn't appear in user-visible content anyway |
| `?___from_store=` | After clicking store switch | Same |
| `/customer/account/`, `/checkout/`, `/wishlist/` | robots.txt | Should be `Disallow:` — check `robots.txt` |
| Tag pages | `site:... inurl:/tag/` | OpenMage tag module — review per-store whether tag pages have any organic value; typically `noindex,follow` |
| Admin URL `/tigerdragon/` | `site:... inurl:/tigerdragon` | MUST be `Disallow:` in robots.txt and `noindex` via `X-Robots-Tag` header. Confirm. |

```bash
# Crawl a few sample URLs and check X-Robots-Tag + meta robots
for u in /tigerdragon/ /customer/account/ /catalogsearch/result/?q=python /?cat=42; do
  echo "=== $u ==="
  curl -sI "https://www.tertiarycourses.com.my$u" | grep -iE 'x-robots|location|cache-control'
done
```

**Sitemap**: Magento's built-in (`Catalog → Google Sitemap`) generates `/sitemap.xml` per store. Verify:
- One sitemap per country domain at `https://<domain>/sitemap.xml`.
- It contains only canonical URLs for that store, not URLs for the SG store.
- `robots.txt` references it: `Sitemap: https://<this-domain>/sitemap.xml`.
- It excludes admin, customer, checkout.

## 3. Core Web Vitals

Run PageSpeed Insights on the canonical course URL of each country. Expect mobile LCP > 3s and INP > 300ms before any work — Ultimo + Prototype.js is heavy.

**Quick wins on this stack:**
- **Merge & minify JS/CSS** via Magento admin (System → Configuration → Developer → JavaScript Settings → Merge=Yes, Minify=Yes). Free, no code. Do for all 4 stores.
- **Image lazy loading** — Ultimo doesn't lazy-load by default. Add `loading="lazy"` to product gallery + category listing image templates in the theme.
- **GH/NG latency**: server is in SG. Put Cloudflare in front (Coolify supports proxy mode). Even cache-passthrough mode cuts TTFB by 200-400ms in West Africa. Coolify subdomain config is in `.htaccess` — no app changes.
- **HTML output cache**: Magento 1 has full_page_cache. Confirm `Cache Storage Management → Full Page Cache` is enabled per store. (Note: clicking the menu was broken pre-migration 065 — that's now fixed.)

**INP**: the worst offender is usually the Prototype.js stack loading synchronously. Defer Prototype.js below the fold is risky — many Magento 1 extensions depend on `Prototype` being globally available before DOMContentLoaded. Don't propose deferring without testing.

## 4. On-page — course pages

### 4a. Per-segment meta title & description rules (HARD RULES)

> **Authoritative standard: [`.claude/rules/seo-meta.md`](../../rules/seo-meta.md)** — rendered title per
> site/segment, stored-bare `meta_title`, description funding lines, keywords, how to write the data
> (SG migration vs MY/GH DB-only, peer-safe bulk updates). Audit against it; where this section differs,
> the rule file wins.

Title and meta description format depends on **SKU prefix** + **store code**. Audit every course page against the matching row:

| Segment            | SKU prefix | Store(s)            | Meta title format                                                                  | Meta description must mention                                                |
|--------------------|------------|---------------------|------------------------------------------------------------------------------------|------------------------------------------------------------------------------|
| SG funded (WSQ / CASL / IBF) | `TGS-` | `singapore` (SG) | `Funded up to 70% WSQ\|CASL\|IBF <Course Name> \| Tertiary Courses Singapore` — prefix + suffix added at RENDER time by `MMD_Seotitle`; stored `meta_title` is BARE | Ends with a badge-derived funding sentence, e.g. "Up to 70% WSQ funding; SkillsFuture Credit claimable." **Never UTAP** (outbound ban) |
| SG non-WSQ         | `C…`       | `default` (SG)      | `<Course Name> \| Tertiary Courses Singapore`                                      | **No funding mention.** Focus on course value, audience, outcomes.            |
| MY                 | `C…` (MY catalogue) | `malaysia` | `HRD Corp Funded <Course Name> \| Tertiary Courses Malaysia` (prefix + postfix at render time) | "HRD Corp claimable" — funding hook is mandatory |
| GH                 | `C…` (GH catalogue) | `ghana` | `<Course Name> \| Tertiary Courses Ghana` | No funding hook (none exists for this market) |

**Title rules — non-negotiable:**

- Every title MUST end with the exact brand suffix in the store table above (`| Tertiary Courses <Country>`). No abbreviations, no `TC SG`, no missing country.
- SG funded courses (TGS-) MUST render starting with `Funded` — `Funded up to 70% IBF` (IBF badge) > `Funded up to 70% CASL` (CASL badge) > `Funded up to 70% WSQ` (other TGS-). `MMD_Seotitle_Block_Html_Head::_fundingPrefix()` does this; Since 2026-10-28 the STORED `meta_title` of SG funded, MY and GH courses holds the full rendered title (prefix + `| Tertiary Courses <Country>`) so the admin field shows it; SG non-WSQ courses and categories stay bare. See `.claude/rules/seo-meta.md`.
- SG non-WSQ titles MUST NOT contain "WSQ", "SkillsFuture", "Funded", or any subsidy word — those are reserved for WSQ courses and dilute relevance if used elsewhere.
- MY course titles: stored AND rendered as `HRD Corp Funded <title> | Tertiary Courses Malaysia`.
- Keep total title length ≤ 60 chars where possible. If `Funded up to 70% WSQ <Course Name> | Tertiary Courses Singapore` exceeds 60 (it usually will — the prefix + suffix are 52 chars), the course name is too long — flag it; don't strip the suffix.

**Meta description rules:**

- 150–160 chars. Must read like a sentence, not a keyword stuffing.
- SG WSQ: name the funding schemes that actually apply to *that* course (check the funding badges on the product — `WSQ, SkillsFuture Credit, PSEA, UTAP, IBF, HRDF, SFEC, Absentee Payroll, MCES` per `MMD_CourseImage_Helper_Data::getAllBadges()`). Don't claim SFEC if the course doesn't have the SFEC badge.
- MY: must contain "HRD Corp claimable".
- SG non-WSQ, GH, NG, BT, IN: focus on outcome / audience / city — no funding language.

### 4b. Detection — curl the title and meta description

```bash
# Adjust the URL per store. Confirms title + meta description in one shot.
curl -sL https://www.tertiarycourses.com.my/<course-slug>.html \
  | grep -iE '<title>|<meta name="description"|<h1'
```

Pass/fail per the table above. Common failures to flag:

- Title ends with `| Tertiary Infotech` or `| Magento` (old default) — must be replaced with the per-store brand suffix.
- TGS- (WSQ) course missing "WSQ" in title.
- MY course missing HRDF in description.
- SG non-WSQ (C-prefix) course mentioning SkillsFuture/WSQ — must be stripped.
- Same title across two countries (e.g. SG and MY identical) — must differ at minimum by the brand-country suffix; ideally also by city/locality token in the course name itself to avoid hreflang-cluster dupe-content suppression.

### 4c. Where these are set in Magento

- Per-store override: **Catalog → Manage Products → [product] → switch Store View → Meta Information tab → Meta Title / Meta Description**. Save at the store scope, NOT default, so each country has its own.
- Bulk audit: dump `catalog_product_entity_varchar` where `attribute_id` matches `meta_title` / `meta_description` and `store_id IN (0,1,…)` to find any row still at default (`store_id=0`) or missing per a country store.
- Reminder: per the auto-memory, CLI `saveAttribute` writes at SG scope, not admin — bulk migrations targeting meta fields must set `store_id` per country and clear stale overrides.

### 4d. Other on-page items

- **H1**: should match the course name (no brand suffix in H1 — the suffix is title-only). Per the auto-memory, `product_name` is sacred — never mutate it for SEO; the suffix lives in `meta_title` only.
- **Schema.org `Course`**: every course page should have JSON-LD with `Course`, `provider` (Tertiary Courses), `hasCourseInstance` (next class date), `offers.price` (in local currency). Check `<head>` for `<script type="application/ld+json">`. Use Rich Results Test (https://search.google.com/test/rich-results) to validate — `curl` strips `<script>` tags so you cannot detect JSON-LD with curl alone.
- **Internal linking**: every course should be reachable from a category page within 2 clicks of homepage. Check via Screaming Frog crawl depth.

**Schema detection note:** `curl` and `WebFetch` cannot reliably see JSON-LD because they strip `<script>`. Use the Rich Results Test, or in the browser run `document.querySelectorAll('script[type="application/ld+json"]')`.

## 5. Country-specific signals

| Country | Signal to verify |
|---------|------------------|
| SG | `en-SG` hreflang; SGD prices; SG address in footer; **WSQ / SkillsFuture branding for TGS- SKUs only**; Google Business Profile at SG address; `+65` phone in footer |
| MY | `en-MY` (and optionally `ms-MY`); MYR prices; KL/PJ address; **HRDF (HRD Corp) branding**; `+60` phone |
| GH | `en-GH`; GHS prices; Accra address; `+233` phone; no funding branding |
| NG | `en-NG`; NGN prices; Lagos/Abuja address; `+234` phone; no funding branding |
| BT | `en-BT`; BTN prices; Thimphu address; `+975` phone; no funding branding |
| IN | `en-IN`; INR prices; India address; `+91` phone; no funding branding |

These are E-E-A-T trustworthiness signals for local rankings. Missing local NAP (Name/Address/Phone) is the single biggest signal Google uses to *not* rank a country variant.

## 6. Tooling

- **Google Search Console** — one property per live site (SG, MY, GH). Verify each is claimed and its Sitemaps tab shows the sitemap. Fixing the indexing emails: section 7.
- **Rich Results Test** — for schema (curl can't see JSON-LD).
- **PageSpeed Insights** — Mobile + Desktop per country URL.
- **Screaming Frog** (if licensed) — crawl with custom robots, set "JavaScript rendering" on, export hreflang errors. This is the one paid tool worth running.
- **Magento admin → Catalog → URL Rewrite Management** — find rewrite chains and 302s that should be 301s.

## 7. Fixing a GSC "Page indexing" email (404 / Redirect error / 5xx / Soft 404)

Properties under angch@tertiaryinfotech.com: `https://www.tertiarycourses.com.sg/` + `sc-domain:tertiarycourses.com.sg`,
`https://www.tertiarycourses.com.my/`, `https://www.tertiarycourses.com.gh/` (URL-prefix; MY/GH verified by meta tag in
`design/head/includes`). A new property reports years of history at once ("First detected 2022"), so the first email is big.

1. **Export the URLs** with the Playwright MCP (signed in already; never type into the Google login, one attempt then ask the
   user). Open `/search-console/index?resource_id=<enc>`, click the reason row (visible element only:
   `text="Not found (404)" >> visible=true`), wait for `/drilldown`, click the visible `span:text-is("EXPORT")`, then
   mouse-click the centre of the visible "Download CSV" box (`locator.click()` on it does not fire the download) and
   `saveAs` into the repo's `.playwright-mcp/` (the only dir Playwright may write). Zip → `Table.csv` (max 1,000 rows).
   item_key = base64 of bytes `08 03 18 <r> 20 02`: r 13 = 404 `CAMYDSAC`, 14 = Soft 404 `CAMYDiAC`, 19 = 5xx `CAMYEyAC`,
   **20 = Redirect error `CAMYFCAC`**, 11 = Page with redirect (never validate: intentional 301s always "fail").
2. **Before any crawl, check the site is not mid-deploy** (`application_deployment_queues` on the partner's coolify-db, or
   `/version.txt`): a compose swap turns whole crawl blocks into `0 000` / `0 503` (GH 2026-12-15: 11 pushes in a day,
   three swaps hit one session). Re-crawl only the 5xx/000 rows once the last queued deploy has finished.
   **Crawl every row as Googlebot**: `scripts/gsc/crawl.py urls out` (3 parallel; partner boxes have 2 CPUs).
   `1 200` fixed · `0 404` dead · `1 404` 301→dead (repoint the source) · `0 200` live. 5xx rows are usually deploy /
   outage windows and now 404 or 200; Redirect error rows are usually old `-NN` ladder slugs that now 301 in one hop.
   A `10 301` (max-redirs hit) row = an INACTIVE category's growing `-N` ladder (one rung per deploy): audit EVERY RP row
   for multi-hop chains, repoint the rungs at the bare slug's successor, rename the category key `<key>-retired-gh-inactive`
   (never a trailing number: boot's `fix-collision-suffix.php` strips `-<digits>`), then reindex `catalog_url` 2-3 times
   and confirm the row count holds (GH 2026-12-17, 3,223 rows).
3. **Classify the 404 paths in that site's DB** (`scripts/gsc/classify.sql`): disabled course / inactive category still
   owning its slug, an RP row whose target is dead, or no trace (legacy `…-malaysia.html`, deep `parent/child` paths).
   **Watch `store_id`**: an RP row on store 1 does nothing on MY (store 2) or GH.
4. **Map** with `scripts/gsc/match.py` (inputs: `live_catalogue.sql` output, disabled detail, SG's own RP targets for the
   same paths read-only from the SG DB). Reuse an SG target only if it is live on this site. Review every row by eye and
   override wrong pairs; SG targets can be SG-only repurposes (meta-platforms → Codex Masterclass) that are wrong elsewhere.
   Leave kids / tuition / tours / legacy M-E-K brochure PDFs / stale mp4 as 404 (correct; tell the user). Old enquiry paths
   (`corporate-training`, `in-house-training`, `enquiries/feedback/course-feedback`, `enquiries.html`) map to the site's own
   live CMS pages (`customised-training.html`, `course-feedback.html`, `customer-service`; list `cms_page` for the store).
   Curl every distinct target: all must be `0 200`. A deep `parent/child/leaf.html` whose leaf is a LIVE category maps to
   that category's own flat request_path (match.py's `cat-name` guess can miss it; take it from live.tsv by category id).
5. **Apply** `scripts/gsc/gensql.py <dir> <store_id> <base_url> <tag>` → SQL with backup tables first, `-retired` url_key on
   the disabled course/inactive category (guarded: never an enabled/active one), store-scoped RP rows, inbound-301 and
   search-redirect flattening. MY/GH = partner DB only, never a repo migration; SG = an SG-guarded migration + live apply.
   Then reindex `catalog_product_flat` + `catalog_category_flat` and flush, as www-data.
6. **Re-crawl** the GSC rows AND every live course/category page (must stay 200). New `0 404` rows that were `0 200`
   before = disabled courses that were being served from the page cache (see trap below): same fix, next pass.
   Repeat until only intentional 404s remain; a 301 that lands on a disabled repurposed course needs that course retired too.
7. **Validate**: `/search-console/index/validation?resource_id=<enc>&item_key=<key>`, click the visible
   "VALIDATE FIX" (never validated) or "START NEW VALIDATION" (failed) via mouse events; confirm "Validation started".
   Start it after the deploy settles, not during the swap window.
   Before reporting, read the state of all four keys (404, Soft 404, 5xx, Redirect error) on EVERY property in one
   Playwright pass and restart each "Validation failed" one; a list of three exports takes >10 min to crawl, so run it in
   the background.

**Sweep the whole table, not just the export (MY, 2026-12-21):** the export is a sample, so fixing only those rows lets the
next crawl find more and the validation fails again. After step 5 run `scripts/gsc/dead_redirects.sql` and fix every row:
`disP` / `inactC` slugs through `gensql.py`; then reindex; then repoint each `deadP` row (`category/course.html` -> a
`-retired` slug, 301->404) at the course's own base-slug target and set its `product_id` / `category_id` to NULL so a
`catalog_url` reindex cannot drop it. Reindex twice and confirm the row count holds. MY had 3,177 such rows.
Reindex with `Mage::getSingleton('index/indexer')->getProcessByCode(...)->reindexEverything()` as www-data: `shell/indexer.php`
is not in the partner image. Also check the sitemap lists `/`, not `/home`: `web/default/cms_home_page` must be the bare
identifier (`home`), because `home|15` does not match the page row.

**Find slugs with no DB row (MY 2026-12-24, 266 paths):** neither the 1,000-row export nor `dead_redirects.sql` shows an old slug
that has no rewrite row. List them from `https://web.archive.org/cdx/search/cdx?url=<host>/&matchType=prefix&fl=original&collapse=urlkey`
plus every older export zip in `.playwright-mcp/`, crawl one URL per unique path, and map the `0 404` rows (step 4).

**Deep URLs of retired courses (GH 2026-12-21, 3,652 rows):** after a `-retired` rename the `catalog_url` reindex points every
`category/<slug>.html` at `category/<slug>-retired.html`, a disabled course = 301 -> 404. The bare slug is fixed by step 5, the
deep ones are not. Run `scripts/gsc/repair_deep.sql` after EVERY such reindex, reindex once more, and confirm the row count holds.

**Nested category paths and the access log (GH 2026-12-24, 897 rows):** `dead_redirects.sql` only audits rows that exist, so an old
`parent/child.html` path of a live category with no row at all is missed, and one such URL fails the whole validation. Before validating,
run `scripts/gsc/nested_paths.py` (every category under its current and historical root names; set `ROOTS` per site) and collect Googlebot
404s: `docker logs <web> | grep -i googlebot | grep '" 404 '`. Map the log slugs by hand; never bulk-copy SG's redirects.

**Soft 404 from empty live categories (GH 2026-12-21, 49 pages):** a live category without courses answers 200 + INDEX. DB-only fix:
category `custom_layout_update` = `<reference name="head"><action method="setRobots"><robots>NOINDEX,FOLLOW</robots></action></reference>`
AND `custom_use_parent_settings` = 0 (NULL makes the flat resource ignore the update), 0 also on every child of those categories
or a child with courses inherits the noindex. Then reindex `catalog_category_flat`. Clear the field when a category gets courses.

**Trap — Soft 404 from the page cache (MY, 2026-12-10, fixed 898bc7ab1):** `MMD_FullPageCache` cached the 404 page that a
disabled course URL renders (the no-route page sets 404 only as a raw `Status` header, code stays 200) and replayed it as
**HTTP 200** with `x-mmd-fpc: HIT`. Symptom: a URL flips 404 → 200 between requests; `curl -D -` shows `x-mmd-fpc`. Test on
a fresh key with an allowed param (`?p=<random>`): first 404 MISS, then 200 HIT = poisoned. Partner opcache has
`validate_timestamps=0`: a `docker cp` hot-patch needs `opcache_invalidate()` from a web request, graceful is not enough.

## Output format

```
EXECUTIVE SUMMARY
- Top 3 issues blocking organic growth on this site
- Quick wins (config-only, no code) the user can apply today

CROSS-STORE / HREFLANG
- Issue (Severity High/Med/Low): Evidence, Impact, Fix

INDEXABILITY
- ... same shape

CORE WEB VITALS
- ... same shape, with PageSpeed scores per country

ON-PAGE & SCHEMA
- ... same shape, with sample course URL evidence

PRIORITISED ACTION PLAN
1. Blocking / critical (broken indexation, etc.) — owner + ETA
2. High impact (CWV, schema, hreflang fixes)
3. Quick wins (config toggles)
4. Long-term (content strategy, link building)
```

## Invariants — these are HARD RULES, never recommend changing them

These two are non-negotiable. Past audits suggested touching them and broke
the storefront / clobbered structured data. Flag any audit finding that
*depends* on changing either as "won't fix" with a one-line reason.

1. **Course title (product `name`) is immutable.**
   The `catalog_product_entity_varchar.value` for `name` is the H1 on the
   product page, the `name` in JSON-LD Course schema, the anchor text on
   every internal link, the line item on every order/registration, the
   subject in transactional emails, and the source of the URL key. Do NOT
   recommend rewriting it for SEO keyword density, brand suffix injection,
   title-length compliance, or duplicate-content disambiguation. If a meta
   improvement requires a longer/shorter title, put the change in
   `meta_title` only — never in `name`. Same rule for course `sku`.
   Reference: [[feedback_product_name_is_sacred]] in `.claude/memory/`.

2. **Category URLs are short-path only — `/<url_key>.html`, never
   `/parent/.../<url_key>.html`.**
   Enforced by the `MMD_FlatCategoryUrl` module (class-rewrite of
   `Mage_Catalog_Model_Url::getCategoryRequestPath`). Do NOT recommend:
   - Re-enabling the deep category path for "breadcrumb URL parity" or
     similar SEO intuitions — deep paths are explicitly unwanted.
   - Disabling `MMD_FlatCategoryUrl` or reverting it to stock behavior.
   - Setting `catalog/seo/product_use_categories = 1` to "improve internal
     link signals" — products are also short-path (no category prefix).
   - Adding observers / class rewrites that prepend parent path on
     `_refreshCategoryRewrites` or `getCategoryUrlPath`.
   If a recommendation would change a URL, it must result in a flatter
   URL, not a deeper one. Existing long-path *deep-path* rewrites stay as
   301 sources (save-rewrites-history) — they preserve link equity.

3. **Every active category MUST resolve at the clean `/<url_key>.html`
   with NO collision suffix — `-1`, `-2`, … `-33` on a live category URL
   is a BUG, not a valid URL.**
   The canonical request_path of an enabled (`is_active=1`) category must
   be exactly `<url_key>.html`. A suffixed canonical
   (`aws-practice-exams-33.html`) means the clean base path is squatted by
   a *stale* rewrite and the flat-URL job kept bumping the suffix on every
   reindex. This is the one case where you DO clean up rewrites:
   - **A save-history redirect that squats a base url_key needed by a
     different *live* category must yield.** A 301 from a former url_key of
     category X that now blocks the live category Y from claiming
     `/<url_key>.html` is link-equity-negative *and* breaks Y's canonical —
     delete (or re-point) the squatter so Y gets the clean path. This is
     the exception to "never delete redirects": deep-path → flat redirects
     are kept; base-key squatters that collide with a live category are not.
   - **Suffix explosion is real on this install.** Repeated
     reindex/force-flatten runs accumulate temporary `XXXXXXXX_TIMESTAMP`
     id_path save-history rewrites (thousands of them) that each bump the
     next canonical suffix. Purging the stale temp-suffix redirect chain
     for a category lets its canonical fall back to the clean base path.
   - **Detection (run this in every audit):** enumerate every
     `is_active=1` category's canonical rewrite per store and flag any whose
     `request_path` matches `-[0-9]+\.html$`, plus any that 404 or 301 when
     fetched. A genuinely duplicate url_key between two *live* sibling
     categories is a content fix (rename one url_key), not a suffix.
   ```sql
   -- collision-suffixed canonicals on LIVE categories (per store_id)
   SELECT r.store_id, r.category_id, r.request_path
   FROM core_url_rewrite r
   JOIN catalog_category_entity_int a
     ON a.entity_id = r.category_id AND a.store_id = 0
     AND a.attribute_id = (SELECT attribute_id FROM eav_attribute
        WHERE attribute_code='is_active' AND entity_type_id=3)
   WHERE r.product_id IS NULL AND r.options IS NULL
     AND r.id_path LIKE 'category/%' AND a.value = 1
     AND r.request_path REGEXP '-[0-9]+\\.html$';
   ```
   ```bash
   # accessibility sweep — every category URL must be 200, no 301/404
   # (build /tmp/cats.txt from the per-store request_path list first)
   awk '{print "url = \"https://www.<host>/" $0 "\""; print "output = \"/dev/null\""}' \
     /tmp/cats.txt > /tmp/cfg
   curl -Z --parallel-max 12 -s -K /tmp/cfg \
     --write-out '%{http_code} %{url_effective} -> [%{redirect_url}]\n' \
     | grep -v '^200 '   # anything printed is a category that is not cleanly reachable
   ```
   Disabled (`is_active=0`) categories and other-store categories correctly
   404 on a given host — do NOT flag those.

## Anti-patterns — don't recommend

- Don't recommend rel=canonical from country domain to SG. That suppresses the country domain. Self-canonical per store.
- Don't recommend `noindex` on country stores to "fix duplicate content". Hreflang is the right tool for that.
- Don't recommend disabling Magento URL rewrites. The whole site depends on them.
- Don't recommend pushing PageSpeed score above 70 on mobile without acknowledging that Magento 1 + Ultimo has a structural ceiling around 60-75 without a CDN + heavy theme work.
- Don't suggest the user buy SEMrush/Ahrefs without first checking what they already have access to.
- Don't add "WSQ", "SkillsFuture", or any subsidy keyword to SG non-WSQ (C-prefix) course titles or descriptions — it dilutes WSQ-course relevance and misrepresents non-funded courses.
- Don't add "HRDF" / funding language to GH / NG / BT / IN course meta — no such scheme applies, and it's misleading.
- Don't drop the `| Tertiary Courses <Country>` brand suffix to save title characters. If the title is too long, the *course name* is too long — flag the course, don't strip the brand.
- Don't write per-store meta at the default scope (`store_id=0`) — it will leak across all stores. Always save Meta Title / Meta Description at the country store scope.
