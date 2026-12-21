# CLAUDE.md

Guidance for Claude Code when working in this repository.

## Behavioral Guidelines

Four core principles for reducing coding mistakes (adapted from
[andrej-karpathy-skills](https://github.com/multica-ai/andrej-karpathy-skills/blob/main/CLAUDE.md)).
They govern *how* to work in this repo and sit above the project-specific rules below.

1. **Think before coding.** *"Don't assume. Don't hide confusion. Surface
   tradeoffs."* State assumptions explicitly, present multiple interpretations
   rather than silently picking one, and raise confusion **before**
   implementation begins.

2. **Simplicity first.** *"Minimum code that solves the problem. Nothing
   speculative."* No unrequested features, unnecessary abstractions, premature
   error handling, or speculative flexibility. If the code could be
   significantly shorter, rewrite it.

3. **Surgical changes.** *"Touch only what you must. Clean up only your own
   mess."* Match the current style of the file you're editing, don't refactor
   unrelated code, and only remove imports/functions that *your* change made
   obsolete — not pre-existing dead code. (In this repo: prefer a small,
   reviewable migration or a scoped override over a sweeping rewrite.)

4. **Goal-driven execution.** *"Define success criteria. Loop until verified."*
   Convert a vague task into testable objectives with explicit verification
   steps; for multi-step work, lay out a brief plan with checkpoints rather
   than relying on continuous back-and-forth. (Here, "verified" means the
   mandatory pre-push checks below pass — lint, instantiation, route, migration
   dry-run.)

The aim: fewer unnecessary diffs, no overengineered rewrites, and clarifying
questions raised *before* a mistake is committed.

## Project Overview

OpenMage 1.x (Magento 1 LTS v20.12.3) customized as a Course Registration + LMS (Learning Management) system for **Tertiary Infotech Academy**. PHP 8.2, MySQL 5.7, Apache, Docker. Deployed to Coolify; local dev via `docker-compose`.

**Business reality — keep this in mind for every change:**

- **All products are courses** (instructor-led trainings, workshops, certifications). There is **no physical inventory and no shipping**. Stock, weight, dimensions, shipping methods, tracking numbers, and similar Magento concepts do not apply — if a feature surfaces them, hide / disable / repurpose them rather than wiring them up.
- **All deliveries are virtual or classroom-based** (in-person classroom, live online, or hybrid). The "shopping" flow is really a course-registration flow; prefer renaming labels to match (e.g. "Order" → "Registration", "Customer" → "Learner") rather than fighting the underlying schema.
- **Franchise model — one store per website (2026-07 change; supersedes the old
  "one install, six store views" model).** Each franchise **partner hosts their own
  server + DB** for their own website, and the **same codebase** (this repo) is deployed
  to each. Every deployed site serves **exactly one store** — no Magento multi-website /
  multi-store-view fan-out on a single install, no shared cross-country catalog, and
  **no cross-site redirects** (a partner domain must never 301 to another partner's
  domain). Treat each site as fully standalone. Active partner sites:
  - 🇸🇬 Singapore — `www.tertiarycourses.com.sg`
  - 🇲🇾 Malaysia — `www.tertiarycourses.com.my`
  - 🇬🇭 Ghana — `www.tertiarycourses.com.gh`
  - **Retired — these stores no longer exist:** Nigeria (`com.ng`), India (`co.in`),
    Bhutan (`tertiarycourses.bt`), and the **Infotech** store (`tertiaryinfotech.edu.sg`).
    Only SG, MY, GH remain. Legacy multi-store features — the admin Store View bar /
    `MMD_Branchscope` switcher, cross-store hreflang + per-host sitemaps — assumed one
    install serving many hosts and are now obsolete / per-site only; revisit before
    relying on them. Country-safe migration guards matter MORE (same migrations run on
    every partner server, whose schemas may have diverged). See memory
    `project_franchise_one_store_per_site`.
- **No shipping cost, ever.** Shipping is disabled across all stores and there is no shipping line on any quote, order, invoice, or email template. If you see code that adds, calculates, or displays shipping_amount / shipping_method / shipping_tax_amount, treat it as legacy noise — leave it at zero or remove the surfacing.
- **GST is non-standard for Singapore** and intentionally diverges from Magento's tax engine. SG GST is calculated on the **original course list price** (the catalog price before any discount), **not** the discounted subtotal and **not** any custom-option adjustments. Don't "fix" this to match Magento's stock behavior — the override is deliberate so funded learners (SkillsFuture / WSQ subsidies discount the fee but GST still settles on the pre-subsidy amount as the tax authority expects). Other countries (MY/NG/GH/BT/IN) use their own logic per their tax regimes.
- **Country-specific funding hooks** matter for marketing & checkout: SG SkillsFuture / WSQ / IBF, MY HRDC. Don't strip these references when refactoring storefront templates.
- **Course code (SKU) prefix conventions** — use these to gate per-segment storefront/template logic:
  - 🇸🇬 SG **WSQ** courses: SKU starts with `TGS-` (the SKU *is* the SkillsFuture course reference).
  - 🇸🇬 SG **non-WSQ** courses: SKU starts with `C` (e.g. `C6`, `C009`).
  - 🌏 **Partner stores (MY/GH):** their catalogues are clones of SG's non-WSQ courses and use the **same `C`-prefix SKUs** (e.g. `C978` on `.com.my`). `M`-prefix SKUs are legacy partner codes. So a `C` SKU alone never means "SG" — always pair it with the store code.
  When a feature should only fire for one segment (funding tiles, subsidy badges, WSQ-specific copy), key off the SKU prefix **and** `Mage::app()->getStore()->getCode()` together — never assume "all SG = WSQ" or "all C-prefix = SG".
- **HARD RULE — non-WSQ schedule template matches its WSQ twin when the day counts match.** A C-prefix course and the TGS- twin its Funding block links to, running the **same number of days** (non-WSQ `duration` ÷ 7.5 vs the WSQ template's series letter A=1…E=5), **must** be on the same template code — `(SG) WSQ-B09 …` ⇒ `B09 …`. Match on the code, never the weekday names; only the non-WSQ side moves. Different day counts ⇒ the rule does not apply (user's choice). The switch is a code path (`CoursesaveController::switchScheduleTemplateAction`), never SQL. Audit/fix the whole catalogue with `~/.claude/skills/non-wsq-schedule/align_templates.php` (run in the web container; `--apply` to switch). A conversion, repurpose or duration change is not finished while a same-day pair is mismatched.
- **HARD RULE — every active course is visible (user rule 2026-11-20).** Active = enabled (`status = 1`). Every enabled course — WSQ, IBF, CASL and any other `TGS-` course, and every `C`-prefix course — must have visibility "Catalog, Search" (4) at every scope, so it appears in category pages, search and the course-code search. Nothing may set an enabled course to "Not Visible Individually": not the TMS availability sync (`/courses/api_availability` only stores the SSG course code and support period), not a migration, not a script. To take a course off the storefront, **disable** it (with the slug-retire 301 pattern). Enforced by `scripts/audit/check-active-courses-visible.php` (run in the web container; exit 1 lists hidden courses; `--fix` as www-data restores, reindexes and flushes). Run it on SG prod after any change to course status, visibility, the availability sync, or a bulk catalogue migration; the change is not finished until it prints `OK`. Incident: the sync hid 42 enabled courses, so searching `TGS-2026066894` landed on the generic funded-courses page.
- **HARD RULE — every active course allows registration (user rule 2026-11-20).** Active = enabled (`status = 1`). Nothing may close, disable or hide registration for an enabled course: no "Registration temporarily unavailable" notice, no `setIsSalable(false)` / `catalog_product_is_salable_after` observer, no out-of-stock flag, no API or feed that drops or 404s a course because SSG has no future run, the funding period lapsed or a renewal is pending. The TMS availability record (`mmd_course_availability`, `Helper_Data::getCourseAvailability`) is information only (SSG course code, support period). To stop registration for a course, **disable** it. When SSG has no future run for an enabled course, `/courses/api_availability` answers TMS with `runs_needed` and TMS publishes the course's website schedule to TPGateway (ai-lms-tms `lib/ssg/courseRunsNeeded.ts`). Enforced three ways: `scripts/audit/check-registration-open.sh` (static; the edit hook `.claude/hooks/registration-gate-on-edit.sh` runs it after every code edit and the push gate `.claude/hooks/git-push-gate.sh` blocks the push) and `scripts/audit/check-active-courses-registrable.php` (run in the web container; exit 1 lists enabled courses that cannot be registered for; `--fix` as www-data puts them back in stock and flushes). Run the PHP check on SG prod after any change to course status, stock, the availability sync or a bulk catalogue migration; the change is not finished until it prints `OK`. Incident: the availability gate (commit 2982e739b, removed) closed registration on enabled CASL/WSQ courses such as `TGS-2026066894` whenever TMS reported no future SkillsFuture run.
- **HARD RULE — the sync cannot change a course; a person approves every course change (user rule 2026-11-20).** The TMS availability sync (`/courses/api_availability`) has **no write to the catalogue**: it cannot edit, hide, disable or close a course. It stores the SSG status for information and, when a status changes, emails the approver (`MMD_Courses_Helper_Changenotice`, config `courses/availability/approver_email`, default `angch@tertiaryinfotech.com`; the value `none` switches it off for local development). Disabling or hiding a course is always a human decision. Guardrail: the PreToolUse hook `.claude/hooks/course-change-guard.py` (Edit / Write / MultiEdit / Bash) turns any edit that gives the sync a catalogue write, and any code, migration or command that disables or hides a course, into a permission prompt the admin must approve. Never work around the prompt; when the admin is away, email the proposed change to the approver and wait.
- **HARD RULE — every WSQ and CASL course carries the SFC, SFEC and PSEA badges (user rule 2026-11-20).** Every enabled `TGS-` course with the `WSQ` or `CASL` badge (not IBF) must have the `SkillsFuture Credit`, `SFEC` and `PSEA` badge tags, unless the admin asks to remove one for a named course. A new or converted WSQ / CASL course gets all three when it is created. Write them through `MMD_CourseImage_Helper_Data::syncProductTags` (same path as the Edit Course checkboxes), never raw SQL. UTAP is not part of this rule: it is set per course from the NTUC list.
- **HARD RULE — a course-code search goes to the course page (user rule 2026-11-20).** Searching a course code (the SKU, any case, e.g. `TGS-2026066894` or `C138`) on the storefront must 302 to that course's page whenever the course is enabled, and the term's `catalogsearch_query.redirect` must hold that course URL so the admin Search Terms list shows it. Code: `MMD_SearchFallback_ResultController::_courseCodeUrl` + `_recordCourseCodeSearch` (runs before the matcher and overwrites any stored redirect). Never point a course-code term at a category or fallback page. Verify with `curl -o /dev/null -w '%{redirect_url}' '<site>/catalogsearch/result/?q=<code>'`. If a code search misses, check the course's visibility first (rule above).
- **HARD RULE — SG search terms lead to a WSQ course or a category, never a non-WSQ course (user rule 2026-12-05).** On SG every `catalogsearch_query.redirect` points at a `TGS-` course page or a category page; only a course-code search (`C138`, zero-padded `c0138`) opens its C course. The auto-matcher (`MMD_SearchFallback_Model_Matcher`, `fundedOnly`) never picks a C course on a site that sells funded courses (MY/GH unaffected). Audit: `scripts/audit/check-search-redirects-funded-only.php` in the SG web container (exit 1 lists offenders; `--fix` as www-data re-matches and backs up old values).
- **HARD RULE — Google Calendar is write-only, one way (user rule 2026-12-14).** ai-lms-tms creates and edits the Google Calendar events of WSQ / CASL / IBF (`TGS-`) classes; ai-mms does it for non-WSQ (`C`) classes, and a `C` order never creates a calendar event in ai-lms-tms. Nothing is read from Google Calendar back into a class, schedule, Meet link, roster or the Admin Calendar (which is `course_runs` + `course_run_enrolments`). Writer: `MMD_RoleManager_Model_Cron_GoogleCalendarSync`. **No cron** (user rule 2026-12-14, "disable all the auto google calendar sync cron jobs"): every code path that adds a learner to a class or edits a class fires `Mage::dispatchEvent('mmd_class_changed', array('run_id' => ...))` and the writer pushes that one class at once; a new roster / class write path must fire it too. A storefront request (checkout, QR check-in) never calls Google: it marks the class (`gcal_guests_hash = 'pending'`) and the every-minute class formation worker writes it (`drain()`). Manual fallback: the class page's **Sync to Google Calendar** button (`adminhtml/classes/syncGoogle`). What it writes (as ai-lms-tms, user request 2026-12-18, Agentic Workflows → Registration → Non-WSQ Registration Subflow): **nothing until the class is Confirmed** (learners and a confirmed trainer, `ClassDrive::isConfirmed`; accepting the invitation fires `mmd_class_changed`); then **one non-recurring event per class day** (day 1 = `course_runs.gcal_event_id`, the other days in `mmd_class_gcal_day`, migration 2014; an event already on the start day naming the course or class id is linked as day 1, never a second one; a legacy recurring series is turned into day events the next time the class is written), a Meet link made whatever the class type when the class has none (saved to `course_runs.virtual_link`, the class page's Virtual Class Link) and copied onto every other day's event (conferenceId / conferenceSolution / entryPoints, as ai-lms-tms `classMeetOf`), every registered learner **and the trainer** added as guests of every day (`course_runs.gcal_guests_hash` = guests + days, migration 2000), the trainer made Meet co-host; every Calendar write uses `sendUpdates=none`: Google never emails anyone about being added or about a change to the event, and guests cannot see each other. A removed class loses every day's event (`removeClassEvents`). Do not call `CalendarRunSync::refresh` or `GoogleCalendarRefresh` from a cron again.
- **The admin panel is rebranded** as "Tertiary Infotech Academy — Magento Management System". Treat the admin as a TMS for instructors + operations staff, not a generic e-commerce backoffice.

### LMS data model — single source of truth

This is an **LMS** built on Magento, not a generic e-commerce store. The storefront IS the course-registration portal. Read this before touching any code that involves users, orders, classes, trainers, or rosters.

**Frontend invariant (do not break)**: the storefront cart, checkout, payment, success page, and transactional emails follow stock Magento + Ultimo. **A non-WSQ class forms at checkout** (since 2026-05-22, commit 52c3511f3): `MMD_CustomOptions_Model_Observer::quoteSubmitSuccess` (event `sales_model_service_quote_submit_after`, CustomOptions `config.xml`; only while the Custom Options module is enabled) calls `CourseRunEnrolmentService::assignOrderItem()` for each visible order item, inside a try/catch that only logs, so the learner is on the class roster the moment the order is placed. It does nothing slow in the request: the `mmd_class_changed` it fires only marks the class (Google Calendar `gcal_guests_hash = 'pending'`, `trainer_invite_due`, `class_mail_due`), and the every-minute `ClassFormation` worker does the Google, invitation and mail work and also forms any class the checkout missed. No other observer on `sales_order_place_after` or `checkout_*` does class formation. One more order-time hook, by user rule 2026-12-17: `MMD_Courses_Model_LmsOrderPush` observes `sales_order_place_after` to send a funded (TGS-) order to the LMS-TMS; it only notes the order number and, at shutdown, hands each order to a background process (`scripts/maintenance/lms-order-push.php <number> --checkout`), and catches every error, so checkout is never slowed or failed. Apache mod_php (this image) has no `fastcgi_finish_request()` and holds the buyer's page open until every shutdown function ends (measured 2026-12-18), so slow work in a shutdown function still slows checkout. Any new order-time hook must follow the same pattern.

**Six axioms** (every future change must preserve these):

1. **Product = Course.** `catalog_product_entity` rows are courses. `sku` = course code; `name` = course title.
2. **Class identity = `(course_code, course_title, course_start_date)`.** Two orders for the same SKU on the same date join the same class. A different date = a different class even if the course is identical.
3. **Class storage = one `course_runs` row.** Columns: `product_id`, `course_sku`, `course_start_date`, `course_start_time`, `course_end_date`, `course_end_time`, `trainer_option_id`, `vacancy`. PK `run_id`. Human label `class_id` formatted `C######` (e.g. `C000042`) — a single per-site sequence starting `C000001`, uniform on every site (2026-07 change; migration 832 renumbered the historical `SG######`/`MY######`/`GH######`/`NG######` ids). Generated by `MMD_RoleManager_Helper_Data::nextClassId()` with `CLASS_ID_PREFIX` — reuse this helper, do not invent another ID scheme.
4. **Order = Registration.** A `sales_flat_order_item` carrying the "Course Date" + "Course Time" custom-option values IS the learner registering for that class. The Magento order table is the registration table — never add a parallel registration table.
5. **Roster = `course_run_enrolments`** rows for a given `run_id`. `UNIQUE KEY (product_id, run_id, learner_email)` means inserts are idempotent — re-running materialisation never duplicates.
6. **Users = the six-role union, with unified accounts.** The Users admin page (`adminhtml/rolemanagement/index`) lists `admin_user` (Trainer / Developer / Marketing / Admin / Super Admin operators) plus `customer_entity` (Learners). **As of the 2026-06 account-unification refactor, every storefront learner ALSO gets a shadow `admin_user`** (username = email, `learner` role in `mmd_user_role_map`, created `is_active = 0`) with its password kept in sync with the customer account — so learners can eventually log into the dashboard. This is handled by **`MMD_AccountSync`** (observers on `customer_save_after` + `admin_user_save_after`) and the backfill `scripts/maintenance/backfill-learner-dashboard-accounts.php`. The Users page excludes pure-learner shadow `admin_user`s from its operator list (`HAVING roles <> 'learner'`) so each person shows once. See memory `project-account-unification`.

**Materialisation flow** (at checkout, with the every-minute worker as catch-up; both call the same idempotent service):

```
Storefront checkout                            Backend (cron, every 1 min)

customer_entity ──► sales_flat_order           orders the checkout missed
  (Learner)          (Registration)
        │                                                   │
        ▼                                                   ▼
[CustomOptions quoteSubmitSuccess]                [Cron_ClassFormation]
        │                                                   │
        └─────────────────────────┬─────────────────────────┘
                                  ▼
            CourseRunEnrolmentService::assignOrderItem()
                                  │
        ┌─────────────────────────┴─────────────────────────┐
        ▼                                                   ▼
   course_runs                                    course_run_enrolments
   (Class instance,                               (Roster row,
    keyed by class_id)                             UNIQUE on product/run/email)
```

**Controlling files** (modify with care — these are the load-bearing pieces):

- `app/code/local/MMD/RoleManager/Model/CourseRunEnrolmentService.php` — parses date/time custom options, finds or creates `course_runs`, inserts into `course_run_enrolments`. 20+ date-format fallbacks. Idempotent via `INSERT IGNORE`. Only non-WSQ / unfunded C-prefix course codes (`C` + digit) materialise classes — TGS- (external system), M- (partner legacy) and all other SKUs are skipped, as are bundle/configurable children (guard mirrored in the admin Create New Class action and the Agent API `add_class` op; migration 846 removed the historical non-C runs).
- `app/code/local/MMD/RoleManager/Model/Cron/ClassFormation.php` — the every-minute backend worker: calls the service for every new order (catch-up for anything the checkout observer missed; a no-op for orders already formed, thanks to `INSERT IGNORE`) and does the slow work the checkout only marks (Google Calendar `drain()`, trainer invitations `processDue()`, late class mail `processDue()`). Reads `sales_flat_order` only; tracks "last processed" in `core_config_data['mmd/class_formation/last_processed_order_id']`. Never modifies sales tables.
- `app/code/local/MMD/CustomOptions/Model/Observer.php::quoteSubmitSuccess` — the checkout hook (`sales_model_service_quote_submit_after`) that forms the class at once; its code comment still says "TGS class enrolment bridge", but the service only forms classes for C-prefix courses. Keep it cheap: no Google, mail or HTTP call in it.
- `app/code/local/MMD/RoleManager/Helper/Data.php::nextClassId()` — generates the `C000042`-style identifiers (uniform `C` prefix via `CLASS_ID_PREFIX`).
- `app/code/local/MMD/RoleManager/controllers/Adminhtml/ClassesController.php` + `template/rolemanager/classes.phtml` — admin grid (Class Management → All Classes) listing every class with roster count, date, trainer, state.
- `app/design/adminhtml/default/default/template/rolemanager/management.phtml` — Users page; UNIONs `admin_user` + `customer_entity` and joins `sales_flat_order` for learner's home store + first-order date.
- `scripts/maintenance/backfill-class-rosters.php` — one-shot CLI to materialise historical orders. Resumable via `core_config_data['mmd/class_formation/backfill_last_id']`.
- **Trainer Assignment (non-WSQ classes, as ai-lms-tms; user rules 2026-12-17)** — `Model/TrainerInvitationService.php`, `Model/Cron/TrainerInvitation.php`, `Model/TrainerInvitationTrigger.php`, migration 2013. Two triggers: **event** (`mmd_class_changed` marks `course_runs.trainer_invite_due`; the every-minute `ClassFormation` worker calls `processDue()`, so storefront requests never send mail) and **schedule** (Monday 10:00 `run()`: a sweep of classes with learners and no trainer; hourly `remind()`, user rule 2026-12-18: one reminder 3 days after an unanswered invitation, and at 7 days the invitation expires and the next trainer is invited; `REMIND_AFTER_DAYS` / `EXPIRE_AFTER_DAYS`). An Accept click on a class that already has a trainer is refused automatically (the manual Block Reply switch was removed 2026-12-18). Both need `mmd/trainer_invitation/auto_enabled = 1`. `notReadyReason()` is the one readiness check (C code, not TMS-run, not ended, not paused, learners, no trainer, no invitation out). Invitations and reminders go by email and WhatsApp; WhatsApp is a queue (`mmd_trainer_whatsapp_notification`) the WhatsApp agent polls at `GET/POST /courses/api_trainer_whatsapp` (trainer-reminders key). Every approved trainer invited and none accepted → one escalation email to `mmd/trainer_invitation/alert_to|alert_cc` (SG: To deepa@ + tansc@, Cc danny@ + angch@, migration 2015; empty = `mmd/sop_alert/to|cc`) per episode. **Ranking** (`Helper/Trainer.php::rankedProductTrainerAccounts`): default trainer (one, `mmd_product_trainer.is_default`; it gets the FIRST INVITATION and is never assigned automatically: a class's trainer is set only by an accepted invitation or by staff by hand, and a default trainer who declines or does not answer leaves the class vacant while the next trainer is invited, user rule 2026-12-18) → starred (max 3, `is_starred`) → average 1–5 review score, then classes conducted (ended classes of this course with a learner present); a trainer teaching another class at the same time is skipped. Accepting gives the trainer's account the `trainer` role at once (`_ensureTrainerAccount`: the invitation's account, else the one with that email, else a new active account; an inactive account is switched on; user rule 2026-12-18) and fires `mmd_class_changed`, so the Google event gets the trainer as Meet co-host (`sendUpdates=none`). The trainer's own copy of the 7-day and 3-day class emails carries a Trainer checklist (attendance every session, class survey before the end; `ClassLearnerMail::_trainerChecklist`). **Late confirmation** (user rule 2026-12-18): `mmd_class_changed` marks a class starting within 7 days (`course_runs.class_mail_due`, migration 2016) and the every-minute worker calls `ClassLearnerMail::processDue()`, which sends the class emails not yet sent (Welcome to LMS, and Final Class Confirmation if missed) to learners and trainer at once; the latest is 09:00 site time on the class's first day (`LATE_CUTOFF`). Safety net (user rule 2026-12-18: every Confirmed class's learners and trainer get Welcome to LMS, latest 09:00 on the class day): `ClassLearnerMail::sweep()`, cron `30 7-21 * * *`, re-runs the catch-up over every Confirmed class starting within 3 days; the ledger stops repeats. The daily 10:00 run is unchanged. **Class status** = `Helper/Data.php::classStatus()` everywhere (All Classes, class page, Admin Calendar): Confirmed = trainer + learners; Pending until a trainer accepts; Cancelled = no learners on/after the start date, or TMS-cancelled.
- `app/code/local/MMD/Courses/Model/LmsOrderPush.php` — funded (TGS-) orders go to the LMS-TMS Order Enrolment flow **the moment they are placed or cancelled, with all their details, and no cron** (user rule 2026-12-17; replaces the every-minute `mmd_courses_lms_order_trigger` cron of 2026-12-16 and the LMS's 10-minute job). Observers `sales_order_place_after` and `order_cancel_after` (Singapore only, off unless `mmd/lms_order_trigger/enabled = 1`) note the order; a background process started at the end of the request (so the buyer's page never waits) makes one POST to the LMS `/api/external/mms-order` carries `{dryRun:false, pull:true, orders:[…]}`, one registration-feed receipt per TGS- item (`TmsRegistrationFeed::orderReceipts`: learner, course, dates and times, run ID, sponsorship, payment, the Enhanced SFEC tick (`facts.enhancedSfec`), the item's Funding Eligibility choice (`facts.fundingEligibility`) and the order's payment option code (`facts.paymentMethod`), plus `company` from the order's company fields or billing company, with the UEN and contact person from SG checkout step 2, and `learner` {nric, dateOfBirth, nationality, educationLevel} for a self-sponsored order; both built in the receipt itself (`TmsRegistrationFeed::orderParties`), so the feed pull carries them too and a later feed copy never drops them; the LMS pre-fills its SWDA/IBF Personal Form from `learner` and its company form from `company`). `pull:true` also makes the LMS read the feed (`/courses/api_tms_registration_feed`), so an order an earlier call missed comes in with the next one. **Only TGS- registrations ever go to the LMS (user rule 2026-12-19)**: the push and the feed (every purpose, calendar included) carry TGS- items only; a non-WSQ (C-) registration never leaves the storefront for the LMS (`TmsRegistrationFeed::salesItemSelect`; the only non-WSQ data sent is `ClassCompletedPush`'s ended-class summary for trainer payroll, with no learner details). **Receipt check**: the LMS answers `savedItemIds`; an item missing there and still missing on a second look 45 s later (`GET ?orderItemIds=`) is emailed as an escalation, To `mmd/lms_order_trigger/alert_to`, Cc `mmd/lms_order_trigger/alert_cc` (edited on Agentic Workflows → WSQ Registration → Email Alerts; Tertiary: danny@ To, angch@ Cc), live site only. Resend or preview by hand: `php scripts/maintenance/lms-order-push.php <number> [--dry-run] [--cancelled]`. **Order status Enrolled (user rule 2026-12-17)**: once the learner is enrolled on TPGateway and on the class of the TMS Admin Calendar, the LMS-TMS calls back `POST /courses/api_tms_order_enrolled` (feed key `mmd/tms_registration/feed_api_key`, `dryRun` default true; `MMD_Courses_Model_TmsOrderEnrolled`); when every live TGS- item of the order is reported (`mmd_tms_order_enrolment`, migration 2012) the order status becomes `enrolled` (label Enrolled, mapped to states new and processing: only the status changes), with a history note and no customer email. Not reported: the order keeps Pending / Processing; a complete, cancelled, closed or held order is never changed. Agentic Workflows → Registration → WSQ Registration (SG only) draws it. LMS address and key: `mmd/lms_order_trigger/lms_url` / `api_key`, else the trainer-import ones; only a plain https address is called. Log: `var/log/lms-order-push.log`.
- **Self-sponsored WSQ / IBF learner details go to the LMS complete, so the LMS can skip the SWDA Personal Form (user request 2026-12-20).** SG checkout step 2 for a funded self-sponsored (or mixed) cart asks for the name as per NRIC, NRIC/FIN, date of birth, nationality, highest education, an **8-digit Singapore mobile** (the Telephone box becomes "Mobile Number", required, `validate-sg-mobile` / `Helper_Registration::sgMobileValid`) and **"Will you use SkillsFuture Credit (SFC)?"** (No by default; `sales_flat_quote|order.mmd_learner_uses_sfc`, migration 2029). A Yes also asks for the **SkillsFuture Credit amount to claim** (user request 2026-12-20; box filled in with the nett fee with GST of the self-sponsored course(s), `Helper_Registration::sfcClaimMax`, more than 0 and no more than that; `mmd_learner_sfc_amount`, migration 2032; shown in the registration email's "SkillsFuture Credit (SFC)" row). The receipt's `learner` carries `{nric, dateOfBirth, nationality, educationLevel, usesSfc, sfcAmount}` (the LMS keeps `sfcAmount` as the form's declared amount until SSG gives the claim's own); the LMS (`orderDirectEnrol` in ai-lms-tms `lib/orderIntake/orderIntakeRule.ts`) enrols the learner on TPGateway at once when each value passes its SWDA form's own check; a Yes with its amount is enrolled at once too and the LMS emails the proforma invoice for the claim (LMS rule 2026-12-20); a Yes without an amount, a missing value or an IBF course (no IBF-STS answers here) still gets the Personal Form, pre-filled. A company-sponsored order always gets the Company Form (the supporting documents are needed). Keep every check here in step with the LMS's (`lib/forms/swdaFieldRules.ts`, `lib/learner/enrolmentDetailRules.ts`); `tests/order-direct-enrol-rule.test.ts` in ai-lms-tms reads these files.
- **The session is saved before a redirect or POST response leaves (live fault 2026-12-20).** Sessions are in MySQL (`session_save = db`, no lock) and PHP writes them only at the end of the request, after Apache has passed the response on, so a browser following a redirect at once read the old session and wrote it back: every real-browser Add to Cart on SG ended with an empty cart. `MMD_FullPageCache_Model_SessionWrite` (frontend `controller_front_send_response_before`) calls `session_write_close()` for redirects and POSTs; nothing may change the session after that event in such a request. The deploy entrypoint flushes the Redis cache db with the password from `local.xml` (it was skipped with NOAUTH on every SG deploy, leaving Magento's cached table layouts stale after a migration).

**Hard "don't" list**:
- Don't give learners a shared or default password (user rule 2026-12-20): every account creator sets a random password (`generatePassword`, `getRandomString`, `random_bytes`) and learners sign in by emailed code or reset. Migration 2031 locked every hash held by 2+ accounts (SG: 9,017 admin learner accounts + 7,895 customers; staff roles untouched; originals in `mmd_sec_pw_backup_20261025`). A salted hash only repeats when copied, so `GROUP BY password HAVING COUNT(*) >= 2` must stay empty.
- Don't add a parallel registration / class / learner table.
- Don't add another observer on storefront `checkout_*` or `sales_order_place_after` events for class formation: the one checkout hook is `CustomOptions quoteSubmitSuccess` (DB writes only, errors logged, never fails the order) and the every-minute `ClassFormation` worker is the catch-up. Don't put slow work (Google, mail, HTTP) in either checkout path: mark the class and let the worker do it. The only other order-time hook is `LmsOrderPush` (LMS order hand-off, user rule 2026-12-17), which hands all work to a background process.
- Don't rename `class_id` or alter the `C######` format — downstream UI deep-links and learner-facing certificates depend on it. (Historical cert numbers like `SG000042-001` printed on already-issued certificates keep their old prefix — never rewrite `cert_no`.)
- ~~Don't auto-create admin_user rows for storefront customers~~ — **reversed by the 2026-06 account-unification refactor.** Storefront learners now DO get a shadow `admin_user` (learner role, `is_active = 0`, synced password) via `MMD_AccountSync`. Don't strip that module or the sync observers. Learner shadow accounts stay **inactive** until the learner-role ACL is locked down (so an active learner login can't reach full admin) — see memory `project-account-unification`.

## Pre-push verification (MANDATORY)

**Never `git push` until localhost is verified error-free.** Production redeploys
on every push to `main` (Coolify) and a broken push takes the whole admin down
for the build window. Localhost is the safety net.

Before `git push`:

1. **Lint every changed PHP file** inside the container:
   ```bash
   docker exec ai-mms-web-1 php -l /var/www/html/<path>
   ```
   Repeat per file. Lint clean ≠ runtime clean (next step matters more).

2. **For class rewrites / block overrides / observers** — confirm the class
   actually instantiates against the live config:
   ```bash
   docker exec ai-mms-web-1 php -r "
     require_once '/var/www/html/app/Mage.php';
     Mage::app();
     \$b = Mage::app()->getLayout()->createBlock('<alias>');
     var_dump(get_class(\$b));   // must print the rewritten class
   "
   ```
   If `createBlock` returns `bool(false)` the class is broken / missing / its
   parent fails to load. Common cause: registering a rewrite in `config.xml`
   without committing the matching class file (`git status` will show the
   file as untracked).

3. **Hit the affected route via HTTP** and confirm no fatal:
   ```bash
   curl -sS -o /tmp/p.html -w "HTTP=%{http_code}\n" -L \
       'http://localhost:8080/adminlogin/<route>'
   grep -c "Fatal error\|Uncaught" /tmp/p.html   # must print 0
   ```

4. **Check that every new file is tracked** before pushing:
   ```bash
   git status --short | grep '^??'   # nothing config.xml-referenced should appear here
   ```
   A common failure: editing config.xml to register a rewrite, creating the
   class file alongside it, but never running `git add` on the new file. The
   rewrite ships without its implementation and production fatals.
   `^??` does NOT show **ignored** files — also run
   `scripts/audit/check-ignored-code.sh` (the push gate runs it too). On the
   case-insensitive macOS checkout a lowercase ignore rule hides Magento classes:
   `info.php*` swallowed `RS/Sfec/Block/Info.php` and SG checkout fataled with
   `Class "RS_Sfec_Block_Info" not found` (2026-11-11). Anchor ignore rules
   (`/info.php*`) and never ignore by a bare filename that a Magento class could share.

5. **For ANY new/changed migration — dry-run the REAL `apply.php`, never the
   `mysql` client.** Production runs `apply.php`, whose PDO DSN is
   `charset=utf8` and which **aborts the whole chain on the first failed
   statement** → the container exits non-zero → **every host 502s** until a
   fixed build deploys. `mysql < file` connects latin1 and silently tolerates
   bad bytes, giving false confidence.
   ```bash
   docker exec ai-mms-web-1 php /var/www/html/migrations/apply.php   # must print "applying: NNN ... OK"
   ```
   - **Any INSERT that pulls data from a legacy table** (`catalogsearch_query`,
     old EAV values, anything historically written over a latin1 connection)
     **MUST be UTF-8-sanitised**, or `apply.php` dies on `error 1366 Incorrect
     string value: '\x96…'`. Cheapest safe filter for ASCII data:
     `WHERE LENGTH(col) = CHAR_LENGTH(col)`. `QUOTE()` does NOT fix this — the
     bytes are invalid UTF-8, not an escaping problem. (Real outage 2026-06-05;
     see memory `feedback_migration_applyphp_utf8_outage`.)
   - **Guarded statements: the no-op branch is `'DO 0'`, never `'SELECT 1'`.**
     `IF(@mms_instance='SG', 'UPDATE …', 'SELECT 1')` passes on SG (localhost + prod
     take the TRUE branch) but on every partner the `EXECUTE`d SELECT leaves an unread
     result → next statement fails with PDO 2014 → chain aborts → site down. Real
     outage 2026-10-19: migration 1692 took **Ghana fully down** (503) on its first
     deploy in 7 weeks. `apply.php` now drains row-returning statements as a safety net,
     but write `'DO 0'` anyway and check `grep -n "'SELECT" migrations/NNN-*.sql`.
     A localhost dry-run never exercises the partner (guard-FALSE) path — reason about
     it explicitly. See memory `feedback_migration_prepare_select1_noop_breaks_applyphp`.
   - **Search-term redirect migrations specifically** (`catalogsearch_query.redirect`):
     restore/remap is data-only, never code. Validate every target returns
     200/302 on **its own store domain** (SG→com.sg, MY→com.my, GH→com.gh)
     before shipping — a target that 404s or 301-chains
     re-introduces the dead-ends. Prefer **product page > flat category page >
     empty** (let Magento search); skip homepage bounces. **Only fill
     `redirect IS NULL/''`** — never overwrite an existing intentional
     (product-page) redirect. Match quality: stopword-filtered token overlap,
     drop low-confidence matches rather than ship a wrong redirect.

If any of the five checks fails, **do not push** — fix locally first, re-run
the checks, then push. After pushing, watch `/version.txt` to confirm the
new build timestamp **and** poll `https://www.tertiarycourses.com.sg/` until it
returns 200 (a failed migration shows up here as a sustained 502).

## Development Commands

```bash
# Start local environment
docker-compose up -d

# Local access
# Frontend: http://localhost:8080
# Admin:    http://localhost:8080/<frontName>/  (frontName is in app/etc/local.xml — currently "adminlogin")

# Production
# Admin: each site serves its own admin at <its-domain>/adminlogin/ (e.g. https://www.tertiarycourses.com.sg/adminlogin/). The old tertiaryinfotech.edu.sg store is retired.
# Build timestamp: /version.txt
# Migration status (public, counts only): /media/migrations-status.json

# Run / author DB migrations
# - Drop new *.sql files into migrations/ (numbered prefix, e.g. 017-foo.sql).
# - On deploy, docker/entrypoint.sh runs migrations/apply.php automatically against the container's DB,
#   applying only unseen files and tracking them in the schema_migrations table.
# - Manual local run: docker exec ai-mms-web-1 php /var/www/html/migrations/apply.php
# - First-time bootstrap against an existing DB: php migrations/apply.php --bootstrap (marks all as applied without running).

# Admin panel styling is **plain CSS** in skin/adminhtml/default/default/*.css
# — no node / npm / Tailwind build step. Edit the CSS files directly.

# Code quality (inside web container)
composer php-cs-fixer:fix
composer phpstan
composer phpunit:test
```

## Architecture

### Custom Modules (`app/code/local/MMD/`)

| Module | Purpose |
|--------|---------|
| **RoleManager** | Multi-role admin system: 7 roles (learner, trainer, developer, marketing, admin, training_provider = "Training Provider" (franchisee admin of ONE site; was labelled "Super Admin" until 2026-11), franchise_admin = "Franchise Admin" (SG-only control center over every franchisee + fee collection)) with role selection UI, session-based role switching, and ACL mapping via `mmd_user_role_map`. Canonical display order is defined by `_rolePriority` in `Helper/Data.php`. Sidebar / dashboard-panel switching is keyed on the role CODE, never the label. **Franchise Control Center** (`adminhtml/franchisereport`, template `rolemanager/franchise-report.phtml`): daily 02:30 UTC `FranchiseStatsService` collects C-prefix classes + registrations from SG (local) and MY/GH (`/courses/api_franchise_stats`) into `mmd_franchise_classes` / `mmd_franchise_orders`, bills per billable learner per delivered class into `mmd_franchise_class_fee` (SG + MY exempt; GH USD 20), and `FranchiseControlService` pushes the per-franchisee certificate mode (auto 18:30 vs after-payment) to `/courses/api_franchise_control`; marking a GH class fee paid releases that class's certificates. |
| **EmailLogin** | Rewrites `admin/user` model to support email-based admin login. **Admin login is email-only** in this portal — never expose a username input in the UI. The `admin_user.username` column is still NOT NULL in the schema but is treated as a write-only mirror of `email` (the Role Management create-user flow sets `username = email` automatically). |
| **Courses** | Course/provider CRUD management with admin grid and export. |
| **BankPayment** | Bank transfer payment method with configurable accounts. |
| **FundedPayment** | SG checkout payment options by cart (user rule 2026-12-19; `payment_method_is_active` observer, `Helper/Data.php`, store code `singapore`, `free` never filtered): funded (TGS-) + self-sponsored = **two sections** too (user request 2026-12-20): **Funding Options** (as below) and **Payment Options for the Nett Fee after Subsidy** = `invoicing`, `psea` **PSEA** (only when every course carries the PSEA badge, `Helper_Data::offersPsea`; `MMD_FundedPayment_Model_Psea`, user request 2026-12-20: its note links the MOE PSEA Withdrawal Form, `payment/psea/form_url`, and `/psea-submission/?course=<TGS- codes>`, `payment/psea/customtext`), `bankpayment`, `cash` PayNow, `hitpay` (`cheque` / `citrep` are no longer payment radios there); funded + company-sponsored = **two sections** (user request 2026-12-19): **Funding Options** (WSQ/CASL Funding or IBF-STS Funding, no bracketed note, both required, always selected from the course type: IBF-STS when every course has the IBF badge, else WSQ/CASL, user request 2026-12-20; the learner can change it; payment `additional_information.funding_option` = wsq/ibf, shown on payment info blocks, the checkout sidebar and the registration email "Funding" row, sent to the LMS as receipt `facts.fundingOption` = `cheque`/`citrep`; added above the radios by `Observer::_prependFundingOptions` on the methods.phtml block only, template `mmd/fundedpayment/funding-options.phtml`) and **Payment Options for the Nett Fee after Subsidy** (renamed from "…for the Net Fee Payment", 2026-12-20) = `invoicing`, `sfec` "Enhanced SFEC" (its text says the form and claim guide follow after registration; choosing it sets `enhanced_sfec`, migration 2026), `purchaseorder` e-Invoice, `bankpayment`, `cash`, `hitpay`. On both funded-only carts (self or company, `splitsFunding`) `invoicing` is titled **Invoice for Nett Fee** with the note "Invoice for the nett fee will be sent after the registration." (`payment/invoicing/title_funded|customtext_funded` in the module config.xml; also on the placed order), is listed first (`MMD_FundedPayment_Model_Invoicing` returns sort_order -1 after `isAvailable` saw such a quote) and is selected by default when no method is chosen yet (`funding-options.phtml` after-init script) (user request 2026-12-20); other carts keep "Company Invoicing" in its usual place. Mixed carts keep the **Enhanced SFEC checkbox** (`showsSfecCheckbox`; unticked by default, goes with any radio; saved as payment `additional_information.enhanced_sfec`, shown on payment info blocks and the checkout sidebar; the registration email has an "Enhanced SFEC: Yes / No" row wherever the box was offered; sent to the LMS as receipt `facts.enhancedSfec` for its invoice, stored there in `order_intake.source_payload`); C-only cart = `purchaseorder`, `invoicing`, `bankpayment`, `cash`, `hitpay`, except a C-only cart that is all self-sponsored = `invoicing`, `bankpayment`, `cash` PayNow, `hitpay` only (`METHODS_NON_WSQ_SELF`). **Invoice for Full Payment** (user request 2026-12-20): on a cart or order with no funded course, on SG, MY and GH, `invoicing` is titled "Invoice for Full Payment" with the note "Invoice for the full payment will be sent after the registration." (`payment/invoicing/title_full|customtext_full`, `Helper_Data::fullInvoice`); for a self-sponsored cart it is first and selected by default (`Helper_Data::defaultMethod`, template `mmd/fundedpayment/default-method.phtml`, put BEFORE the radios because `methods.phtml` ends with `payment.init()`). GH is otherwise unfiltered. **MY by Sponsorship**: self = `invoicing`, `bankpay` (DuitNow QR), `bankpayment`, card (`hitpay` or `stripe_payments`, whichever the site has on); company = `hrdcorp` **HRD Corp Funding** (`MMD_FundedPayment_Model_Hrdcorp`, Malaysia only, selected by default), `invoicing` (kept as "Company Invoicing"), `bankpayment`, card. Each shows only when switched on in the MY site's own `core_config_data`; `registration` (MY "Registration only") is never filtered, so MY is unchanged until its settings are switched over. Mixed or other carts (self + company items, TGS- + C- items, no sponsorship chosen) get every option (`METHODS_ALL`) and the checkbox; "WSQ/CASL Funding" only when every item is company-sponsored. Where the company options show, WSQ/CASL and IBF-STS carry a company note (`payment/cheque|citrep/customtext_company` in the module config.xml, rewrites `MMD_FundedPayment_Model_Cheque` / `_Citrep`, also on the placed order); the Company Invoicing note is `payment/invoicing/customtext` (migrations 2022, 2023). **No funding information for non-WSQ courses** (user rule 2026-12-20): an SG cart or order of C- courses only (`Helper_Data::isNonWsqOnly`) shows no Company Invoicing note (rewrite `MMD_FundedPayment_Model_Invoicing`, checkout, order page, emails, PDF) and no cart "Funded courses are not eligible for discount." line; any new payment text or checkout copy must hold to this. Sponsorship = each course's "Sponsorship" option (Employer/Company/Organisation = company, Self = self). The `sfec` radio and "Register Your Interest Only" are never offered on SG. The checkbox sits outside the method forms, so it needs `payment.addAfterInitFunction` to stay enabled (`payment.init()` disables every other input). **Step 2 by cart** (user request 2026-12-19, `Helper/Registration.php`, keyed on the TGS- items' Sponsorship): funded self-sponsored = "Learner Details for SWDA/IBF Funding Application" (no Company; required NRIC/FIN, date of birth, nationality default Singaporean, highest education level); funded company-sponsored = "Company Contact Person Info and Company Details" (required Company Name + UEN, "Company Address"); both = both sets; any C- item, alone or with TGS- items = "Learner Details" with the standard fields (user rule 2026-12-19: a TGS- + C- cart is a non-WSQ cart in step 2; it keeps every payment option and its TGS- items still go to the LMS); with no TGS- item step 3 reads "Payment Information". On MY / GH step 2 is titled "Contact and Company Information" (never "Billing Information"; `Helper_Registration::stepLabel`, user request 2026-12-19). Stored on `sales_flat_quote`/`sales_flat_order` `mmd_learner_*` / `mmd_company_uen` (migration 2024), checked in the browser and in the `saveBilling` predispatch observer with the LMS's SWDA-form rules, sent to the LMS as receipt `learner` + `company.uen`. **One name box and learner rows, every cart, every site** (user requests 2026-12-19): step 2 has one name box in place of First / Last Name (it fills the hidden pair, split at the first space; `Helper_Registration::contactKind`): "Learner Name as per NRIC" (SG funded self-sponsored), "Contact Person Name" (any company-sponsored course, WSQ/IBF or non-WSQ, or more than one pax), else "Learner Name". Non-WSQ (C-) courses: a person registering only themself gives just that one name, which is the certificate name (no learner rows; the buyer is enrolled, a one-word name's "." last name stripped); with more than one pax or a company contact, one row per pax: Learner Name + Learner Email (learner 1 defaults to the contact; emails differ within a course), and class formation enrols each row. Funded (TGS-) courses never have learner rows, whatever the pax (user rule 2026-12-19, confirmed after b4dbdcc1d was reverted): the LMS's SWDA Personal Form collects a self-sponsored learner and its SWDA Company Form collects every learner of a company sign-up, and the LMS issues the certificate in the NRIC name; a company sign-up gives only the Contact Person Name. Multi-pax learner rows are for non-WSQ (C-) courses on SG, MY and GH. The course page no longer shows "Name(s) on Certificate" (any course) or the message boxes of C- courses (`Helper_Registration::isCheckoutOption`, never required of the cart: `MMD_CustomOptions_Model_Catalog_Product_Option::getIsRequire`). Rows are posted as `mmd_reg[learners][<quote item id>][n]`, kept on the cart item (quote item option `mmd_learners`, saved directly: the saveBilling quote save can skip items), copied to the order item at `sales_convert_quote_item_to_order_item` (`product_options.mmd_learners` + a "Learners" `additional_options` line on the order page, emails and invoice), and `CourseRunEnrolmentService::assignOrderItem` enrols every row (an order without rows enrols the buyer, as before). The certificate carries the roster name, so it follows the name given here. **Course page Funding Eligibility follows Sponsorship** (user request 2026-12-19, `customoptions/funding-company-type.phtml`, SG TGS- only): Self-Sponsored hides SME; Employer-Sponsored shows only SME (always 70%), Multinational Corporation and Public Institution (renamed from Government Agency; a saved "Government Agency" cart item reads as Public Institution; both 50% for now, and only when one of them is chosen a note says the subsidy is 50%–70% by each learner's age group and nationality, confirmed from the SWDA company form; the note is a div, not a p, because `catalog/product/view.phtml` sets every p in that column to 16px). No course data changes: the page ticks the course's own hidden value (MNC/Gov = the "Singaporean below 40" 50% value) and posts `mmd_funding[company_type]`; `Helper_Data::fundingCompanyType` makes the cart (`MMD_CustomOptions_Helper_Product_Configuration`) and the order item (`copyFundingCompanyType`, so emails and the LMS feed's `facts.fundingEligibility`) read "Multinational Corporation" / "Public Institution". |
| **CustomOptions** | Enhanced product options with SKU policies (multi-version upgrades). |
| **Enhancedsalesgrid** | Admin sales grid filters and rendering enhancements. |
| **MobileApi** | JSON API (`/mobileapi/*`) for the native learner apps **TC LMS SG / MY / GH** (iOS + Android), same code on every site, **non-WSQ (C-prefix) classes only**. Bearer tokens (`mmd_mobile_session`, SHA-256 hashed) from email+password or an emailed OTP (`mmd_mobile_otp` — NOT the web LMS's session OTP). Reuses the LMS's own logic rather than re-implementing it: self-mark via `MMD_Attendance_Helper_Data::selfMarkPresent` (now takes a `$markedByAdminId`), the in-house survey via `MMD_FeedbackForm_Helper_Data::saveSubmission` (the web form calls the same helper), certificates from `mmd_course_run_certificate`. Unlike the web dashboard it gates every class read on the learner's own enrolment, shows learner courseware columns only, and uses store-local dates. `mmd_mobile_feedback` makes the survey one-per-learner-per-class in the app. App Review account `appreview@tertiarycourses.com.sg` (config `mmd_mobileapi/general/demo_emails`, bcrypt hash in `…/demo_password_hash`) gets SAMPLE data only — never real rosters. In-app account deletion removes the customer + learner-only shadow admin (never a staff account), keeps orders/attendance/certificates. See `docs/mobile-learner-api.md`. |
| **Appeal** | Candidate assessment appeal form, **no Google Form** on any site (user rule 2026-12-20). `/appeal/?course=<SKU>` (layout `appeal.xml`, template `mmd_appeal/form.phtml`, also embedded in SG's category page `assessment-appeal-form.html` = category 437 via cms block 1671 `appeal_landing`; a cached CMS block cannot refill, so a failed post always returns to `/appeal/`). Fields: name, NRIC, email, phone, course title + code, start/end date, date + time of assessment (not in the future), assessor, reasons; Turnstile. Saved in `mmd_appeal_lead` (migration 2030 adds assessment_time, assessor_name, lms_*), then sent to the LMS `POST /api/external/assessment-appeal` (ai-lms-tms table `assessment_appeal`, upsert on site + lead id; `LmsOrderPush::lmsConnection()` address/key; `lms_status` sent/failed/off; hourly `mmd_appeal_lms_retry` re-sends failed ones, max 24 tries, 7 days) and emailed To the Finance team, Cc the Operations team (`mmd_email/staff_teams/*`; partner sites: their own lead mailbox, LMS off). Admin grid `adminhtml/appeallead`. The Course Info tab of every course on SG, MY and GH carries How to Reschedule Your Class and How to Withdraw from the Course (`course_info_class_changes.phtml`, user request 2026-12-20: rendered by `course_info_funding.phtml` for SG funded courses and by `prerequisite.phtml` for all others; no penalty for withdrawing on any site, user decision 2026-12-20: the MY / GH `cancellation-policy.html` CMS pages say the same, changed on the partner DBs; no funding words on non-WSQ courses); the SG funded tab's Appeal step links to `/appeal/?course=<SKU>`. Keep the LMS field check (`lib/appeals/assessmentAppealRule.ts`) in step with `MMD_Appeal_Helper_Data::lmsPayload`. |
| **Reschedule** | Class Reschedule workflow (user request 2026-12-20; drawn on Agentic Workflows → Training → Reschedule, guide id `class-reschedule`; the Agentic Workflows category "Admin" is now labelled **Registration**, id still `admin`). The storefront form `/reschedule` (email + emailed code, 4 steps; `controllers/AjaxController.php`, `mmd_reschedule/form.phtml`) lists the learner's classes that have not started with the dates each can move to (`MMD_Reschedule_Model_Service::nonWsqClasses` / `wsqClasses`). Every request is saved first in `mmd_reschedule_lead` (learner name, email, course title, course code, original and new start date; migration 2033 adds `result_note`, `gcal_cleanup`, `lms_attempts`, `completed_at`), then `Service::process` moves the learner: **non-WSQ (C-)** in ai-mms (`findOrCreateClass`, roster row moved in one transaction, `mmd_class_changed` for the new class so a class with no trainer starts Trainer Assignment; an old class with no learner left is removed with its pending invitations, unless the LMS or calendar import links it, and its trainer is emailed that it is cancelled from the every-minute calendar job); **WSQ (TGS-)** by one POST to the LMS `/api/external/reschedule-request` (ai-lms-tms `lib/reschedule/*`: TPGateway + class + calendar guests, Trainer Assignment for a class with no trainer, an emptied old class set to Cancelled and its calendar events removed; `LmsOrderPush::lmsConnection()` address/key). Status **success** only when the learner was moved; the learner then gets the `Class Reschedule Confirmation` email, Cc the Finance and Operations teams (`mmd_email/staff_teams/*`). Not moved: status new / pending / failed and staff are emailed (To Finance, Cc Operations). The storefront request never calls Google: it stores `gcal_cleanup` and the every-minute cron `mmd_reschedule_calendar` removes the old class's events or the learner's guest entry (`GoogleCalendarSync::removeClassEvents` / `removeGuest`, `sendUpdates=none`); hourly `mmd_reschedule_lms_retry` re-sends WSQ requests the LMS did not answer (24 tries). `mmd_reschedule/automation/non_wsq_mode` = auto (default) or manual (staff press Reschedule Now). Admin grid: Class Management → Reschedule Requests (`adminhtml/reschedulelead`). Keep the LMS contract (`pages/api/external/reschedule-request.ts`) in step with `Service::_moveWsq` / `wsqClasses`. |
| **Refund** | Class Withdrawal workflow (user request 2026-12-21; drawn on Agentic Workflows → Training → Withdrawal, guide id `class-withdrawal`), the twin of Reschedule: `MMD_Refund_Model_Service extends MMD_Reschedule_Model_Service`, `controllers/AjaxController.php` extends the Reschedule one. The Withdrawal Form `/class-withdrawal.html` (CMS page, migration 2035; `mmd_refund/form.phtml`: email + emailed code, 4 steps, a manual fallback for a class not listed) lists the learner's classes that have not started with the order number and the learner's share of the order. Every request is saved first in `mmd_refund_lead` (migration 2034 adds run, class, order and result columns), then `Service::process` takes the learner off the class: **non-WSQ (C-)** in ai-mms (roster row deleted, so off the Admin Calendar; a class with no learner left is removed with its pending invitations, as in Reschedule); **WSQ (TGS-)** by one POST to the LMS `/api/external/withdrawal-request` (ai-lms-tms `lib/reschedule/withdrawalRequest.ts`: the Withdrawal Subflow cancels the TPGateway enrolment itself (user rule 2026-12-21; a TPGateway refusal is reported in What Happened for staff), enrolment Admin Removed, calendar guest removed, an emptied class Cancelled and its events removed; the record of a WSQ request is the LMS's `storefront_class_change`, Admin → Reschedule & Cancel → Website requests; ai-mms keeps the C- records, and its own lead row for both). A class that has started is never changed: status new, staff decide. **The form never pays a refund and never changes the order**: every request emails an alert To the Finance team, Cc the Operations team (`notifyStaff`: refund needed or not, amount to refund, net amount paid, SFC claimed, order number, order amount and payment option on record, class and dates, what happened), and the learner gets `Class Withdrawal Confirmation` once off the class. The storefront request never calls Google: `gcal_cleanup` + every-minute cron `mmd_refund_calendar` (also emails the trainer of a class the request emptied that it is cancelled, Cc the Operations team: `Service::sendClassCancelledToTrainer`, shared with Reschedule, user rule 2026-12-21); hourly `mmd_refund_lms_retry` (24 tries). **Refund Request form** `/refund-request.html` (user request 2026-12-21; category 277, block `refund_landing`, `mmd_refund/refund-form.phtml`, `refund/index/post`): a refund while the learner stays in the class; changes no class, saved as `source = refund-only` and emailed To Finance, Cc Operations. Every "withdraw" link (course Course Info tab, New Order (Singapore) email, FAQ, Enquiries menu) points to `/class-withdrawal.html`; every "refund only" link to `/refund-request.html`; the Course Info tab has How to Request a Refund after How to Withdraw. Admin grid: Class Management → Withdrawal & Refund Requests (`adminhtml/refundlead`, Type column; Withdraw Now / Close, Withdraw Now refuses a refund-only row). The Enquiries menu column is "Learner Support" (migration 2036) and no Enquiries link or the footer leads to a Google Form (2037). Keep the LMS contract (`pages/api/external/withdrawal-request.ts`) in step with `Service::_withdrawWsq`. |
| **Psea** | `/psea-submission/` (SG only): the learner sends their filled PSEA Withdrawal Form (PDF/JPG/PNG, 8 MB, Turnstile). It is emailed with every field To the Finance team (`mmd_email/staff_teams/finance`, else enquiry@), Cc sales@, file attached, and a copy goes to the **PSEA** folder at the top of sales@tertiarycourses.com.sg's My Drive (`MMD_Psea_Helper_Data::saveToDrive` through `ClassDrive::uploadToMyDriveFolder`; created on first use; the Drive description holds the form fields; a Drive failure is logged and the email still goes). No database record (user request 2026-12-20). Linked from the WSQ Funding card's PSEA section and the PSEA payment option. **`/sfc-submission/`** (route `mmd_sfc`, `controllers/Sfc/IndexController.php` extends the PSEA one; user request 2026-12-20): the learner sends their SFC claim ID (required) and a screenshot of the claim, same flow, Drive folder **SFC**; the per-form differences are in `MMD_Psea_Helper_Data::kind()` and the shared template `psea/form.phtml`. The WSQ Funding card's SFC section has **Submit SFC Claim** (the course on MySkillsFuture) + **Submit SFC Evidence** (this page); **Direct Application on SkillsFuture Portal** sits under Register Your Interest (`catalog/product/view/addtocart.phtml`, SG WSQ/CASL only, `MMD_CourseImage_Helper_Data::getSkillsFuturePortalUrl`). |
| **SwdaForm** | Internal SWDA Company Form and SWDA Personal Form (SG only, user request 2026-12-21; replaces the old WSQ grant Excel file and any Google Form; footer "Training Grant and Subsidy" links both, migration 2040). `/swda-company-form/` (route `mmd_swdaform`): course + start date (+ order number), company details with UEN, the learners (up to 50, each with NRIC/FIN, date of birth, nationality, qualification, designation, mobile, email), supporting documents (PDF/JPG/PNG/DOCX/XLSX, 10 files, 8 MB each, 15 MB in all, checked by extension and MIME), Enhanced SFEC, declarations, Turnstile. `/swda-personal-form/` (route `mmd_swdapersonal`, `controllers/Personal/IndexController.php` extends the company one): trainee details, Individual or Employer sponsorship, SkillsFuture Credit (self only). AJAX POST answers `fieldErrors` keyed `learners.0.nric`, so nothing typed is lost; the field rules are the LMS's (`lib/forms/swdaFieldRules.ts`, `orderIntakeRule.ts`) through `MMD_FundedPayment_Helper_Registration`. Emailed through `MMD_LeadMail::notify` (now takes attachments) To the Finance team + sales@, Cc the Operations team (`mmd_email/staff_teams/*`), documents attached. No DB record and no LMS call: the LMS still emails its own SWDA forms after registration. Keep the rules in step with the LMS. |
| **Affiliate** | Affiliate Marketing (Marketing sidebar, after Blog; `adminhtml/affiliate`, marketing / admin / training_provider; migration 1979), modelled on ai-pei's affiliates. Link `/affiliate-<code>` (`Controller_Router` -> `track/index`) sets the 90-day `tc_aff` cookie and redirects home (or `?to=/path`). A frontend `controller_action_postdispatch` observer ties the visitor's cart to the affiliate (`mmd_affiliate_quote`) - never a checkout_* / sales_order_* event, never writes the quote. Cron every 15 min (`Model_Cron`): orders from those quotes become `mmd_affiliate_referral` rows (one per course; learner = order customer), cancelled with the order, and **attended** (commission earned, default 50 per affiliate in the site currency) when the learner has a certificate for the booked class or the class ended with attendance over the certificate threshold. TGS- courses have no MMS attendance: the admin marks them attended. Payouts pay every attended referral of an affiliate (`mmd_affiliate_payout`). Affiliates sign in at `/affiliate/account` with an emailed 6-digit code (no admin_user, no role) to see their referred learners and payout history. |
| **PracticeExam** | Practice exams on **exams.tertiaryinfotech.com** for certification courses. A course is linked to one exam in `mmd_course_practice_exam` (migration 1933; Edit Course → Lesson Details → Course Settings → Practice Exam toggle). Linked courses get a **Practice Exam** section on the class page (after Lesson; trainer of the class + developer/admin roles, never learners): Register all (roster + the class's trainer, via the exams API `POST /api/v1/registrations`, course run id = `class_id`), Refresh, and a **Self-Register** QR that opens the public page `/practiceexam/register/index/run/<id>/k/<hmac>` (signed per class, open from 1 day before the class to 7 days after); self-registering also adds the learner to that class's roster and creates their learner account if needed (`MMD_RoleManager_Helper_Enrol::enrolLearner`, shared with the `/lmslogin` class-code registration). The QR check-in (`/checkin`, `MMD_Attendance_IndexController::_practiceExamHtml`) registers each checked-in learner for the practice exam at once, so name + email (+ optional mobile) is all a learner enters for class, LMS account, attendance and practice exam (success cached 30 days per learner/class; on an API failure it falls back to the Self-Register form). The Take Attendance QR is one class-wide link and the session is picked by the clock: AM 08:00-11:59, PM 12:00-17:59 on a class day, closed otherwise (`MMD_Attendance_Helper_Data::autoSessionKey`). Links to `/lmslogin` from check-in carry `?class=C######&email=` so the Course Run ID is pre-filled and read-only. Off until `mmd_practiceexam/general/api_token` is set in `core_config_data` (set on SG only; never put the token in a migration). |
| **LessonQuiz** | The course **Lesson** (topics > sub topics > URL links, embedded YouTube videos, quizzes) and its quizzes. The Lesson is the `<!-- LSN_DATA: [...] -->` JSON at the top of the course `description` (parser: `MMD_LessonQuiz_Helper_Data::lessonTopics`, the only one: the editor seed and both Lesson cards use it). A Quiz asset stores only `qid`; questions and correct answers live in `mmd_lesson_quiz`, attempts in `mmd_lesson_quiz_attempt` (migration 1949), because the description is printed on the public course page. Never put quiz answers in LSN_DATA. The public course page prints the description through `publicOutline()` (`catalog/product/view/description.phtml`): topics and sub topics only, no LSN_DATA marker and no links, videos or quizzes (user decision 2026-11-21). Editor = `#lsb` in Edit Course > Lesson Details (`js/lesson-builder.js`, styles "Lesson" block in `admin-dashboard.css`); the Edit Quiz dialog saves the quiz straight away over AJAX (`adminhtml/lessonquiz/save`), the Lesson itself on Save. Read view = `template/lessonquiz/lesson-view.phtml` (developer course page, trainer and learner class page): trainers get **Show QR** (full screen, live count) and **Results**; learners get **Take Quiz**. The QR opens the public page `/lessonquiz/index/index/q/<quiz>/run/<run>/k/<hmac>`, a web client of `GET/POST /mobileapi/learner/quiz` (sign in by emailed code or password; scored on the server). The mobile apps use the same endpoints; `learner/class` lists `quizzes[]`. See `docs/mobile-learner-api.md`. The class page ends with **Quiz Results** (trainer of the class + staff; `template/lessonquiz/quiz-results.phtml`, `js/quiz-results.js`, `quiz-results.css`, data `adminhtml/lessonquiz/board` = `Helper_Data::classBoard`): every learner x every quiz of the course, best score per cell, ranked by the total of best scores, and a full-screen **Leaderboard** (podium + bars, refreshes every 15 s); a port of ai-lms-tms `ClassQuizResultsSection` / `QuizLeaderboardOverlay`, keep the two in step. A quiz holds up to 15 questions (`MAX_QUESTIONS`, `MAX_Q` in lesson-builder.js). |
| **QuickBooks** | QuickBooks Online tax invoice for a non-WSQ (C-prefix) registration (`MMD_QuickBooks`, 2026-12-17). Settings on Company Setting > Integrations > QuickBooks (`mmd_quickbooks/api/*`, `mmd_quickbooks/invoice/*`; secret and tokens stored encrypted, off by default so partner sites are untouched). Two connections: `direct` = this site's own Intuit sign-in (Connect to QuickBooks, callback `adminhtml/quickbooks/callback`), `lms` = through the LMS-TMS proxy `/api/quickbooks/proxy`. **Never paste the refresh token the LMS-TMS uses**: Intuit replaces it daily and the old value stops working, so two systems cannot share one. **Never use the LMS-TMS's Intuit apps (app1 / app2) either** (user rule 2026-12-18: the LMS-TMS's QuickBooks must always keep working): `direct` runs on an Intuit app made for this site only, with redirect URI `<site>/adminlogin/quickbooks/callback/`. The order page gets Create QuickBooks Invoice / QuickBooks Invoice PDF; one invoice per order (`mmd_quickbooks_invoice`, migration 2011), number `TC<yy>-<mmdd>-M<last 4 of the order number>`, order number in the Purchase Order # field. TGS- orders are refused (the LMS-TMS invoices funded courses). By hand: `php scripts/maintenance/quickbooks-invoice.php <order number> [--create] [--pdf=FILE]`. Log `var/log/quickbooks.log`. |
| **FlatCategoryUrl** | **HARD RULE — category URLs are always flat.** Class-rewrite of `Mage_Catalog_Model_Url::getCategoryRequestPath` that strips the parent path so every category resolves at `/<url_key>.html`, never `/parent/grandparent/<url_key>.html`. Do NOT disable this module, do NOT add code that prepends parent paths, do NOT "fix" it back to stock behavior — the long deep paths are explicitly unwanted (SEO + UX decision). Applies to every category on the site (each partner site — SG/MY/GH — runs the same code with one store). After deploy, `Catalog URL Rewrites` + `Category Flat Data` indexers must run for the change to take effect on existing data. Collision handling for sibling url_keys is delegated to stock `getUnusedPathByUrlKey` (auto `-1`/`-2`). |
| **CourseImage** | AI cover-image renderer + funding-badge tags. The cover dialog's badge checkboxes drive both the rendered PNG **and** Magento tag writes (`syncProductTags`), so the storefront chips and the cover are guaranteed to match. Storefront catalog list / product view read `getProductBadges()` (filtered to the 9 canonical names) and render colored pills under the course title. Canonical vocabulary: `WSQ, SkillsFuture Credit, PSEA, UTAP, IBF, HRDF, SFEC, Absentee Payroll, MCES` — defined in `Helper/Data.php::getAllBadges()`. CSS palette in `skin/frontend/ultimo/default/css/custom.css` keyed off `getBadgeCssClass()`. Adding a new badge means: append to `getAllBadges()`, add CSS class, seed a `tag` row. **The tags ALSO drive the WSQ Funding card on TGS- courses (2026-08)**: `getWsqFundingNarrativeHtml()` renders canonical per-scheme copy (SFEC/SFC/UTAP/PSEA, links generated from the course's own SKU) gated by the badges, and Edit Course's "Funding and Grant" section is six checkboxes writing those tags — the per-course `funding_and_grant` cms/block is retired for TGS- (non-TGS and partner courses still use the block). See memory `project_funding_checkboxes_via_badge_tags`. |

### Outward-facing APIs — keep the summary in sync (MANDATORY)

Whenever you **build, change, remove, or rename an outward-facing HTTP API** — any
`/courses/api_*` reader, the `MMD_AgentApi` `/agent/api_*` write endpoints, the review
API, the reindex API, or their auth keys — you MUST update **all** of these in the same
change so the documentation never drifts from the code:

1. **The admin API Summary panel** — the `$_apiCategories` (and `$_apiKeys`) array in
   `app/design/adminhtml/default/default/template/dashboard/index.phtml`. This is the
   data-driven table rendered at `adminlogin/dashboard/?panel=api_summary`; adding/editing
   an endpoint means editing that array, not hand-writing markup.
2. **The agent-facing docs** (for `/agent/api_*` changes): `docs/agent-api-spec.md` (the
   terse callable contract) **and** `docs/agent-api-guide.md` (the verbose guide with
   worked examples + edge cases that gets handed to the OpenClaw agent).
3. If the endpoint is agent-invocable, reflect any op/field/error changes in both docs and
   the panel's example request/response.

A change that ships new/changed API behavior without updating (1)+(2) is incomplete. When
in doubt, grep `$_apiCategories` and the two `docs/agent-api-*.md` files for the endpoint
name and reconcile every hit.

### RoleManager Flow

1. **Login** → `Model/Observer.php::onAdminLogin` loads roles from `mmd_user_role_map` into the admin session.
2. **Single role** → Applied immediately via `Helper/Data.php::applyRoleAcl`.
3. **Multiple roles** → Session flagged, predispatch observer redirects to role selection page.
4. **Role selection** → `RoleselectController` validates and applies the chosen role's ACL group.
5. **Role switching** → `RoleswitchController` handles AJAX role switches from the header dropdown.

Current state: all roles temporarily inherit the "Administrators" ACL group (full access). Per-role ACL restrictions are TODO — search for `applyRoleAcl` TODO comments.

### Two-Layer Role System

- `mmd_user_role_map` (custom): maps `user_id → role_code` (+ `is_primary` flag).
- `admin_role` + `admin_rule` (standard Magento ACL): groups & rules.
- `applyRoleAcl()` bridges the two by updating the admin user's `parent_id` in `admin_role` to point at the matching ACL group.

### Admin Theme

**MANDATORY: every admin page must follow the `backend-design` skill.** When building or modifying any adminhtml UI — new modules, dashboards, grids, modals, buttons, badges, pagers — load the `backend-design` skill first and align to its design tokens (color palette, button styles, grid density, badge shapes, pagination treatment). The skill encodes the visual conventions of this dark admin theme; ignoring it produces pages that look like third-party Magento modules instead of part of the LMS. This applies even for tiny additions like a new pagination strip or a single button — small components that drift quickly turn into visual noise across screens. If a design decision isn't covered by the skill, propose the addition there first rather than ad-libbing.

**Store View bar (LEGACY — one store per site now).** Under the franchise model each site has a single store, so there is nothing to switch between; the `.dcf-store-switcher` / `MMD_Branchscope_Block_Store_Switcher` six-country pill bar (SG/MY/GH/NG/BT/IN) is legacy from the old multi-store install. Don't build new UI that depends on it; if it still renders, it should show only the one active store. The old contract: CSS lives in `skin/adminhtml/default/default/admin-dashboard.css` under "Global Store View bar"; markup contract + role gating live in the `backend-design` skill ("Store View bar" section). If a route already renders an inline bar (Edit Course preserves `course_id`/`mode`/`dev_back` across switches), add a suppression branch in `Switcher.php::_toHtml()` for that route so the global one doesn't double up.

- Dark theme: `skin/adminhtml/default/default/dark-theme.css`
- Role Management grid + modal: `app/design/adminhtml/default/default/template/rolemanager/management.phtml` (styles are inline; iterates roles by `getAllRoles()` order — edit `_roleLabels` in Helper/Data.php to reorder everywhere)
- Custom header (role switcher + avatar menu): `app/design/adminhtml/default/default/template/page/header.phtml`
- Custom sidebar (role-aware): `app/design/adminhtml/default/default/template/page/menu.phtml`
- Login page: `app/design/adminhtml/default/default/template/login.phtml` (standalone, not Magento layout)
- Role-selection page: `app/design/adminhtml/default/default/template/rolemanager/role-select.phtml`
- Gotcha: legacy `boxes.css` has high-specificity `#page-login` rules; use ID selectors to override.

### Admin CSS — known traps

These are non-obvious lessons from real incidents. Read before editing any admin-theme CSS.

**Cascade order matters: `sidebar-nav.css` loads AFTER `dark-theme.css`.** Both files declare `!important` rules for the same selectors (`.admin-main`, `.admin-main .middle`, `.admin-main .main-col-inner`). Because they have equal specificity, the later file wins. Edits to dark-theme.css that look correct will silently lose to sidebar-nav.css. When overriding admin-shell layout rules, put the override in `sidebar-nav.css` itself (preferred) or use body-prefixed selectors at the end of the file. Incident: a "flush-left" override added to dark-theme.css had zero visible effect for the entire session until the actual rules in sidebar-nav.css were edited.

**Never extract page-scoped inline CSS into a shared admin stylesheet without re-scoping global selectors (`body`, `html`, `*`).** `rolemanager.css` is loaded on FOUR admin pages via `layout/rolemanager.xml` (`adminhtml_rolemanagement_index`, `_roleselect_index`, `_cpgenerator_index`, `_seometadata_index`). When `role-select.phtml`'s inline `<style>` was extracted into rolemanager.css, its `body { display: flex; justify-content: center; ... }` and `* { margin:0; padding:0 }` rules lost their natural page-scope and bled onto every page that loaded the file. The body flex-center pushed `.admin-sidebar-layout` into the viewport middle, producing a "huge dead space" between the sidebar and the content that no `.admin-main` padding override could ever fix. Always scope extracted rules with `body:has(.<page-marker>)` or a unique parent class. Incident: hours of chasing phantom padding while the real centerer was 100 lines above in the same file.

**Diagnose layout bugs by computed style, not source grep.** Source-grepping CSS files misses three categories: rules added by merged bundles, body-class-specific rules at the bottom of large files, and rules in files the page actually loads but you didn't search. Use playwright (`browser_evaluate`) to dump computed `marginLeft`/`paddingLeft`/`width`/`left` for every ancestor of the offending element, AND list every matched CSS rule from `document.styleSheets`. That found the role-select bleed in 60 seconds after hours of `grep`. Pattern: walk up `el.parentElement`, log each ancestor's box geometry, then enumerate `[...document.styleSheets].flatMap(s => [...s.cssRules]).filter(r => r.selectorText matches target)`.

### Storefront — banner / theme media

**`.dockerignore` for `media/` must use negation patterns.** A blanket `media/` exclusion fixes Coolify build timeouts (350MB+ context was failing the build with silent `build.sh` exit 255) but silently breaks theme-baked assets — banner images, certification logos, transactional email logo. The repo commits ~358MB under `media/`, of which:
- `media/wysiwyg/` (~1MB) — banners, cert logos, theme decorations. **Required in image.**
- `media/email/`, `media/favicon/`, `media/whatsapp.png` — small, required.
- `media/catalog/category/` (~250MB), `media/catalog/product/` (~107MB) — user-uploaded galleries; served from Cloudflare R2 at runtime, **must stay excluded**.

Current `.dockerignore` excludes `media/` then re-includes the small theme dirs by negation. Don't revert to a blanket exclusion — it'll restore the build OOM. Don't revert to no exclusion — it'll restore the 350MB-context-timeout. The negation form is the only correct shape.

**Magento CSS/JS merge bundles need their target dirs to exist and be www-data-writable on every container start.** `docker/entrypoint.sh` clears `media/css/*`, `media/css_secure/*`, `media/js/*` so deploys pick up new CSS. But on a fresh Coolify volume (or one where the volume was mounted root-owned), Magento's first-request bundle write fails silently — `<link href="/media/css/<hash>.css">` then 404s and the whole admin renders as unstyled HTML. Entrypoint now `mkdir -p` and `chown -R www-data` those three dirs on every boot. If you ever see the storefront or admin lose all styling after a deploy, check those dirs first (`ls -la /var/www/html/media/css/`).

**Storefront banners use Ultimo's `.owl-wrapper-outer.autoHeight` — pin a fixed height in `custom.css`.** Without it, a slow/broken/swapped banner image collapses the slideshow row and reflows the whole homepage. The current rule (`custom.css`, search for "Storefront homepage banner") locks the slide AND `<img>` to 404px with `object-fit:cover` so any image state preserves the layout band.

### Database Migrations

- Repo dirs:
  - `migrations/` — production-bound numbered `*.sql` + `apply.php` runner.
  - `scripts/local-dev/` — local-only fixups (e.g. set localhost base URL, disable admin CAPTCHA). Never auto-applied on deploy.
- `apply.php` uses a `schema_migrations` ledger so each `.sql` runs at most once per DB.
- On first-run against a pre-existing production DB (no ledger yet, `admin_user` already populated), `apply.php` enters **tolerant mode** and swallows idempotency errors (MySQL 1050/1051/1060/1061/1068/1091) for that single run so previously-applied DDL doesn't abort the chain. Future runs are strict.
- Keep new migrations idempotent anyway (`INSERT IGNORE`, `ON DUPLICATE KEY UPDATE`, etc.) — safer on re-runs.
- **Every SG-content migration must be SG-guarded** (`@is_sg`) — blog posts, course copy, funding text, redirects. Migrations run on every partner DB too: 13 unguarded blog migrations (e.g. `1087`, `1088`, `307`, `311`) published ~21 Singapore WSQ/SkillsFuture blog posts on `.com.my`.

### Deployment

- Every site (SG, NG, GH, MY) auto-deploys on push to `main` via its own Coolify instance's GitHub App git source — no GitHub Actions workflow involved. See `docs/country-instance-runbook.md` §3.4 for the GitHub App source setup (GH and MY were migrated off a GitHub-Actions-triggered Coolify API call on 2026-06-23; that workflow has been removed).
- `Dockerfile` builds the image; `docker/entrypoint.sh` runs at container start:
  1. Clears Magento runtime cache (`var/cache`, `var/full_page_cache`, `var/tmp`, `var/locks`).
  2. Runs `migrations/apply.php` with retry/backoff while DB comes up.
  3. `exec apache2-foreground`.
- If migrations fail after retries, the container exits non-zero so Coolify keeps the previous container — never serve traffic against a stale schema.
- Build timestamp written to `version.txt` at build time; visible at `/version.txt` and in the admin footer.
- `.dockerignore` excludes `.git` and the bulk of `media/`. Small theme-baked subdirs (`media/wysiwyg/`, `media/email/`, `media/favicon/`, `media/whatsapp.png`, `media/.htaccess`) are re-included by negation so banners + cert logos + transactional email logo are present at the served path. User-uploaded `catalog/product` and `catalog/category` galleries stay excluded (R2-served).

### Key Config

- `app/etc/local.xml`: DB credentials, encryption key, admin frontName. **Gitignored** — start from `local.xml.example`.
- `.env`: MySQL passwords, API keys. **Gitignored** — start from `.env.example`.
- `docker/php.ini`: 512M memory, 300s timeout, Asia/Singapore tz, OPcache with `validate_timestamps=1`, session lifetime effectively forever.
- `docker/entrypoint.sh`: runtime cache clear + auto-migration.
- `composer.json`: OpenMage LTS + PHP 8.x polyfills.

### Community Modules

- **Stripe_Payments** + **Hitpay_Pay** — payment gateways.
- **Aschroder_SMTPPro** — SMTP email transport.
- **Infortis_Ultimo** — premium frontend theme (`skin/frontend/ultimo/`).

## Self-improvement journal (MANDATORY)

This project has a real history of repeating the same non-obvious bugs
(flat-catalog stale reads, admin-theme overrides that silently break stock
Magento UX, etc.). To stop relearning the same lessons, every Claude
session works against a persistent journal at
`~/.claude/projects/-Users-alfredang-projects-tertiary-ai-mms/memory/`.

**At the start of every task**, scan `MEMORY.md` for entries whose
description matches the work area (anything touching product attribute
saves, indexing, admin grids, or storefront caching must consult the
flat-catalog / admin-checkbox entries before suggesting an approach).
If a memory contradicts what the code seems to show, verify against
current code before acting — memories are point-in-time, not live state.

**After every non-obvious fix** — i.e. anything where the surprise came
from invisible behavior (cache layer, indexer, theme override, hidden
ACL, env-var injection, gateway quirk) rather than from a syntax/logic
bug visible in the diff — write or update a `feedback`-type memory
capturing:

- The rule (what to do or avoid)
- **Why:** the concrete incident or constraint that justifies the rule
- **How to apply:** when this rule kicks in, and the working code
  pattern (link to the file:line that demonstrates it)

Then add a one-line pointer to `MEMORY.md` so the index stays current.

The system-reminder context loads `MEMORY.md` into every new conversation
automatically — so a lesson written once carries forward to every future
session, without the human having to re-explain it. This is the
"self-improvement" loop: **read first, fix, write what was learned,
never repeat.**

## Skills (`.claude/skills/`)

| Skill | When to use |
|-------|-------------|
| **openmage-code-reviewer** | Reviewing OpenMage 1.x / MMD module code — local-codepool, ACL, migration patterns specific to this repo. Not Magento 2. |
| **openmage-module-developer** | Scaffolding a new MMD module — controllers, models, observers, class rewrites, migrations. |
| **openmage-frontend-developer** | Customer-facing storefront work — Ultimo theme, layout XML, phtml, Prototype/jQuery, hreflang. |
| **backend-design** | Styling or reviewing any adminhtml UI — design tokens, buttons, grids, toolbars, badges. Use to keep the dark admin theme visually consistent. |
| **seo-audit** | Per-site SEO audit (SG / MY / GH — each a standalone site) — indexability, Core Web Vitals, schema for course pages. The title / description / keyword standard it audits against is **`.claude/rules/seo-meta.md`** — follow it whenever a course or category is created, renamed or repurposed. |
| **marketing-seo-audit** | Generic SEO method from coreyhaines31/marketingskills — title-tag patterns, meta description rules (150–160 chars, keyword, CTA), bulk-audit table, AI-writing tells. The project `seo-audit` rules win on conflict. |
| **lead-magnets** | Planning lead-magnet content for course sales — SkillsFuture/HRDC hooks, course syllabus PDFs, trial classes. |
| **add-country-store** | Onboarding a new franchise partner — stand up their own server + DB, deploy this codebase, set base_url + currency/locale, Coolify + DNS handoff (one store per site). |
| **course-url-change** | Changing a course's URL slug (`url_key`) — makes the old URL 301 permanently to the new one so nothing 404s. Also the site-wide audit for course URLs / search redirects that 404. |
| **trainer-profile** | Writing or fixing a trainer profile on a course page's Trainers tab. **Hard rule: exactly two paragraphs, at least 2000 characters, contextualised to the course, the course's SEO keywords embedded, the trainer's LinkedIn link last** (model: Dr. Alfred Ang on `wsq-agentic-ai-applications-with-claude-code`); `trainer_bio.py` checks it and emits the stored HTML. Data-only, applied live with a backup. |
| **mysql** | Schema design, indexing, query tuning, migrations, transactions. |
| **web-accessibility** | Building / reviewing UI for a11y — WCAG 2.1, ARIA, contrast, keyboard nav. |
| **find-skills** | Discovering and installing new skills via `npx skills find [query]`. |
