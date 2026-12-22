# MailerLite → Hostinger Reach migration plan (Dec 2026)

Goal: every newsletter and every subscriber feed runs on Hostinger Reach, and the MailerLite
Power plan (USD 239/mo, next charge **1 Jan 2027**) is cancelled after the tests pass.
First real launch: **Monday 21 Dec 2026, 08:00 SGT**, small and SG only.

## Progress log

- 18 Dec: Reach 50000 bought (24 months, to 18 Dec 2028) on newsletter@tertiaryinfotech.com, resource 64027543.
  (Google sign-in lands on sales@tertiarycourses.com.sg, which has its own free Reach 64027197.)
- 18 Dec: imported 26,741 MailerLite opt-outs (tag ML-unsubscribed, marked unsubscribed), SG 18,263 active
  (waves 1-3), MY 3,162, GH 16, past order emails SG 10,119 / MY 17 / GH 3 (orders-recent / orders-2019-22 /
  orders-old). Junk and gov.sg skipped everywhere.
- 18 Dec: n8n.tertiaryinfotech.com: "Email Automation v8" (32 steps) and "SSG Course Enquiry V6" add enquirers
  to Reach (tags SG + src-enquiry) through the credential "Hostinger Reach API (newsletter)". Backups in var/n8n-backup/.
- Code: `contacts` mode (leads, orders, API into Reach; blasts stay on MailerLite), hourly order sync, daily
  junk clean-up (gov.sg, role and no-reply mailboxes are unsubscribed and tagged junk-filter).
- 18 Dec night: the first opt-out marking stopped early (a 429 read as an empty page → "0 to mark"), so the
  opt-outs were NOT yet unsubscribed; the scan now stops on an error, and marking re-runs overnight. The
  ML-unsubscribed tag keeps them out of every send segment meanwhile. Running three jobs at once from one Mac
  got that IP a Cloudflare 1015 block from Reach (the sites were unaffected): run Reach jobs one at a time.
- 18 Dec night: **MY and GH newsletters switched to Reach** (`primary`): segments "MY subscribers"
  c34bd1d6-2df4-4c4b-b142-3a20b8ba5d7d (3,177) and "GH subscribers" b7f311f4-f0ac-4397-ac83-fc4c42a5e3c3 (19),
  each = site tag AND NOT ML-unsubscribed AND subscribed. Senders "Tertiary Courses Malaysia" / "Tertiary
  Courses Ghana" <newsletter@tertiaryinfotech.com>. MY and GH set `cleanup_junk = 0` (one clean-up per profile, on SG).
- 19 Dec: **SG switched to Reach** (`primary`). The user chose to send Monday to ALL "SG subscribers"
  (cce9f401, 28,593) instead of wave 1, accepting the deliverability risk. Plan limit 50,000 recipients/month.
  The "SG wave 1" and "reach-test" segments were then deleted at the user's request (the wave-1/2/3 TAGS remain on the contacts).
  Newsletter #103 (Mon 21 Dec 08:00) moved off MailerLite (campaign cancelled and deleted) to reach:7,
  campaign 0451bf71. Segment "SG subscribers" cce9f401-8ed8-46b9-a2b7-3c73810ece8c = 28,593: MailerLite
  actives in waves 1-3 (3,021 + 6,997 + 8,224 = 18,242) plus about 10,350 past-order and LMS contacts
  that were never MailerLite subscribers. Thursday needs a wave-2 segment (5 conditions max per segment).
- 18 Dec night: MY and GH n8n "AI Email Classifier v6" (24 steps each) now post enquirers to their own site's
  /courses/api_subscriber (tags MY/GH + src-enquiry) instead of the MY/GH MailerLite groups. Backup of MY in
  var/n8n-backup/.
- 18 Dec night: LMS past leads (learners, direct and company applications incl. employer contacts, enrolments,
  SSG enrolment records) not already sent to MailerLite: 1,107 → 333 added to SG (src-lms), the rest opted out,
  gov.sg, listed or role. New LMS leads: ai-lms-tms job `sync_leads_to_reach` (built in that repo, hourly).

## Where things stood (18 Dec, start of day)

| Item | State |
|---|---|
| Reach account | newsletter@tertiaryinfotech.com, **still the Free plan** (100 recipients, 200 emails) |
| Sending domain | tertiaryinfotech.com verified: DKIM reach-a/b, SPF include (9/10 lookups), DMARC pass |
| Step 1 code (98ec0dce5) | Live on SG in `mirror` mode: 5 Reach copies sent at the slot, 1 correctly cancelled, none doubled |
| Reach contacts | 14 (2 testers + about 12 SG leads mirrored since 2 Dec) |
| MailerLite | SG 18,202 active / 18,617 unsubscribed, MY 3,180 / 4,661, GH 14 / 1 (2 Dec figures) |
| Import scripts from 2 Dec | Lost (temporary folder wiped). Rebuild them in the repo. |

## Every way a contact reaches MailerLite today

| # | Source | Where | Volume | Change |
|---|---|---|---|---|
| 1 | Website lead forms (course enquiry, corporate, customised, franchise, hiring, SFEC/UTAP) | ai-mms `Mailerlite::subscribeLead` (8 controllers + Leads helper) | about 200 rows on SG | Reach in primary mode; **stop adding hiring applicants** |
| 2 | Order emails | ai-mms cron `mmd_marketing_subscriber_sync` (04:00, `syncOrderEmails`) | 29,559 distinct order emails on SG | Reach |
| 3 | Admin Users page "add to MailerLite" | `RolemanagementController` | manual | Reach |
| 4 | Enquiry emails | n8n on the MY server (`n8n.srv1427406.hstgr.cloud`), workflow "AI Email Classifier v6": 24 HTTP steps | every classified email | Replace with one call to the new ai-mms endpoint. **Bug: all 24 add to the MALAYSIA group.** |
| 5 | Google Sheet "MailerLite Emails" → MailerLite | same n8n, 2 workflows | inactive since Jul | Leave off; backfill the sheet once |
| 6 | WSQ / TGS learners | ai-lms-tms daily 03:00 job `sync_learners_to_mailerlite` | all active LMS learners (gov.sg excluded) | Point at the new ai-mms endpoint |
| 7 | Newsletter blasts, stats, dashboard, admin composer, sent webhook | ai-mms Flyer cron, `MarketingnewsletterController`, dashboard, `Subscriberhistory` | 2 blasts/week per site | `primary` mode (below) |

Not fed into any list today (backfill opportunities, with an existing customer relationship):
- non-WSQ class rosters incl. QR check-in walk-ins and `/lmslogin` sign-ups: 5,734 distinct emails on SG;
- registered customer accounts: 8,133 on SG;
- order emails never synced (the gap between 29,559 order emails and the list);
- the same sources on MY and GH.

Never add: hiring applicants, trainer applicants, gov.sg addresses (kept from the LMS rule), anyone
unsubscribed, bounced or junk in MailerLite.

## Design

1. **One subscriber service in ai-mms** (`Helper_Reach::addContact`) is the only writer to Reach.
   Every contact gets the site tag (SG / MY / GH) and a source tag (`src-order`, `src-lead`,
   `src-enquiry`, `src-lms`, `src-roster`, `src-backfill`). Reach never overwrites an existing
   contact, so importing the unsubscribed people first keeps them unsubscribed for good.
2. **New endpoint `POST /courses/api_subscriber`** (own API key) for n8n and ai-lms-tms. The
   Hostinger token can stop or rebuild VPSs, so it stays on the ai-mms servers only; n8n and the
   LMS never hold it. Update the admin API Summary panel and the API docs in the same change.
3. **`primary` mode per site**: a booked flyer goes to Reach only (send at its slot through the
   existing scheduler). Dashboard stats, "Blasted" status, LinkedIn/Facebook posts and the admin
   composer read Reach. `mirror` stays for testing; `off` = MailerLite as today.
4. **One Reach profile per site**: Reach has no reply-to, so the sender address is where replies
   go. SG keeps newsletter@tertiaryinfotech.com (profile exists). MY and GH each get a profile
   whose sender replies where MailerLite's reply-to points today (sales@tertiarycourses.com.my,
   siraj@tertiarycourses.com.gh), which needs Reach DNS records on each domain (Cloudflare).
5. **Warm-up by engagement**: Reach recipients are tagged `wave-1` (most opens), `wave-2`, `wave-3`
   from MailerLite's open counts; each launch sends to a wider segment.

## Status, 21 Dec 2026

- MailerLite cancelled by the user; it ends on 1 Jan 2027.
- Done: full MailerLite export (kept locally, not in git) and the opt-outs since the import (8) in Reach.
- Still open: the opt-out delta on 28 Dec, saving old campaign stats, clearing the API keys, the LMS job, the n8n workflows.

## Timeline

| When | Step | Who | Check before moving on |
|---|---|---|---|
| Fri 18 | Upgrade Reach to **Pro, 50,000 recipients** (same account) | You | `limits` shows 50,000 / 350,000 |
| Fri 18 | Rebuild the import tool in `scripts/maintenance/` (fresh pull from the MailerLite API per group, incl. bounced/junk) | Me | dry run counts match MailerLite |
| Fri 18 night | Import unsubscribed + bounced + junk first (tag `ML-unsubscribed`, then marked unsubscribed, about 5 h), then active with site + wave tags | Me (script) | Reach counts per tag = MailerLite counts |
| Sat 19 | Build `primary` mode, `api_subscriber`, Reach lead/order/admin feeds, dashboard on Reach stats; local tests | Me | lint, instantiate, routes, apply.php dry run |
| Sat 19 | **Small test 1**: a flyer booked in `primary` mode on localhost, sent by the scheduler to an internal test segment (5-10 staff addresses: Gmail, Outlook, iPhone) | Me + you check inboxes | inbox (not spam), layout, one unsubscribe link works, stats arrive |
| Sun 20 | Push (one batch). **Small test 2 on SG prod**: same test through the live scheduler; a test lead via the website form and via `api_subscriber` lands in Reach with the right tags | Me | all pass |
| Sun 20 10:00 | The pipeline proposes Monday's SG flyer; you approve as usual; it books into Reach | You | booking shows in Reach, nothing in MailerLite |
| **Mon 21 08:00** | **First launch: SG wave 1** (about 3,000 most engaged). Others skip this blast. MY/GH stay on MailerLite. | Auto | delivered, bounces < 2%, spam complaints 0, opens vs MailerLite's 32-40% |
| Mon 21-Tue 22 | n8n: replace the 24 MailerLite steps with one `api_subscriber` call, site tag by mailbox (fixes the Malaysia bug). ai-lms-tms: point its daily job at `api_subscriber`. | Me | a test enquiry lands in Reach |
| Tue 22 | MY + GH Reach profiles: sender, DNS on Cloudflare, small test to internal addresses | Me + you (DNS access) | dkim/spf/dmarc pass |
| Thu 24 08:00 | SG waves 1+2 (about 10,000) | Auto | same checks |
| Mon 28 08:00 | **SG all + MY + GH on Reach** | Auto | same checks |
| **Mon 21 (moved up, user 19 Dec)** | After the 08:00 SG blast passes (bounces <= 2%, no spam complaints): final MailerLite opt-out delta into Reach; full MailerLite export (all statuses + campaign stats); save historic MailerLite campaign stats for the dashboard; clear the MailerLite API key on SG/MY/GH; turn off the LMS job `sync_learners_to_mailerlite`; delete the inactive MailerLite n8n workflows (SG + MY). Then you click "Cancel subscription" | Me, then you | dashboard + lead forms still work |
| Mon 28 | Final MailerLite delta: anyone who unsubscribed since the import is marked unsubscribed in Reach | Me | counts match |
| Tue 29-Wed 30 | **You cancel MailerLite** ("Cancel subscription", never "Pause"); it keeps working until 1 Jan | You | no charge on 1 Jan |
| Thu 31 08:00 | Normal blasts, Reach only | Auto | |
| Early Jan | Backfill old contacts (orders, rosters, customers, the Google Sheet) as `src-backfill`, only people not already in Reach; remove MailerLite code; remove `include:_spf.mlsend.com` from SPF | Me | recipients stay under 50,000 |

## Stop rules

- Any test email lands in spam, or the unsubscribe link fails → stop, the blast stays on MailerLite.
- Bounce rate over 2% or any spam complaints spike in a wave → hold the next wave.
- Monthly emails: at about 40,000 recipients x 8.5 blasts the 350,000 cap is close. Check
  `limits` before each wave; never add backfill contacts in the same week as a wave.

## Decisions needed

1. MY and GH sender (= reply address): sales@tertiarycourses.com.my and siraj@tertiarycourses.com.gh?
2. n8n.tertiaryinfotech.com (72.60.197.117) answered with a **changed SSH host key** on 18 Dec:
   was that server reinstalled? Until confirmed, nobody connects to it.
3. Which mailbox the n8n enquiry classifier watches (its Gmail credential is just "Gmail account"),
   so its enquirers get the right site tag.
4. OK to stop adding hiring applicants to the newsletter (they are added today)?
