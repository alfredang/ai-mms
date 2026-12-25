---
name: newsletter-design
description: Design and continuously improve the SG agentic-flyer newsletter (the MailerLite course flyer). Use when writing/curating a course's flyer pitch, adding a per-course pitch or accent/logo, changing the flyer copy or layout, or working the open-rate/click-rate improvement loop (pre-design + post-blast hooks, learnings log). Covers the HARD RULES, the per-course pitch registry, colour/logo variation, and the data-driven optimisation process. SG-only; the render/flow code is MMD_Marketing.
---

# Newsletter (agentic-flyer) design

The agentic-flyer is the single approved course-flyer the autonomous pipeline
renders for **MailerLite blasts** and the admin **Live Preview**. One renderer
feeds all three surfaces (backend preview, reviewer approval email, MailerLite
blast) so they are always identical. The goal of every design decision is the
**highest open rate and click rate** — measured, not guessed.

**Load this skill** whenever you touch the flyer copy, add/curate a course
pitch, change the colour/logo, or run the improvement loop.

## Where it lives

| Piece | File |
|-------|------|
| Renderer (copy, accent, logo, layout) | `app/code/local/MMD/Marketing/Helper/Flyer.php` |
| Curated per-course pitch registry | `Flyer.php::_curatedPitch()` |
| Topic reframing + generic fallback | `Flyer.php::courseOutcomes()` / `courseHook()` / `parseTopics()` |
| Pipeline (propose/schedule/blast/hooks) | `app/code/local/MMD/Marketing/Model/Cron/Flyer.php` |
| Pre-design hook | `Cron/Flyer.php::preDesignHook()` |
| Post-blast hook + learnings | `Cron/Flyer.php::analyseBlast()` / `designLearnings()` |
| Blast stats capture | `Cron/Flyer.php::syncBlasts()` + webhook `/newsletter-review/index/mlhook` |
| Dashboard "Recent blasts" | `template/dashboard/index.phtml` (mn-blasts) |

## HARD RULES (never break)

1. **Unsubscribe footer** — every design carries the MailerLite `{$unsubscribe}`
   link in the footer. Non-negotiable (also enforced in code).
2. **Classroom only** — the format line says Classroom; never advertise "Live
   Online" (admin decision), UNLESS the admin's own request says online is offered for that blast
   (#101 CCAR-F, 2026-12-11): then patch the hard-coded Format fact to `Classroom or Online` on the row.
3. **Never lift the syllabus verbatim.** The value stack is *outcomes*
   ("what you'll walk out able to do"), not the course-page topic list.
4. **Never ship the same generic lines on every flyer, and NEVER re-send an
   identical design after a change-request.** The copy (hook / outcomes /
   learning journey) is **AI-generated per course** from the course's own
   content — and, on a rework, from the manager's feedback. It is **not a
   template**. "Start from zero", "learn by doing", "build something real" and
   any line that could apply to any course are BANNED — name the actual tools,
   concepts and deliverables of THIS course. A regeneration that produces the
   same flyer the manager just rejected is the bug this loop exists to prevent.
5. **Feedback MUST be incorporated before a new approval email is sent — no
   exceptions.** On a change-request, `regenerateOnChanges()` (a) regenerates the
   copy FROM the manager's feedback (retrying on transient Claude failure), (b)
   **holds and re-sends nothing** if generation can't produce copy — it must never
   fall back to re-emailing the rejected design — and (c) diff-guards the new body
   against the rejected one, regenerating again if byte-identical. The prompt is
   given the rejected version and told to make the rewrite clearly different and
   act on every point. A "same design re-sent after I reject" is a P1 bug.
6. **One active flow per course** — `createProposal()` refuses a second live
   flyer for a course already pending/scheduled.
7. **Non-production never emails the managers** — `sendForReview()` no-ops on any
   non-`tertiarycourses.com.*` base_url (localhost), so a dev/test run can't
   spam angch@/tansc@ with broken links. Override for a test env only via
   `mmd_marketing/newsletter/allow_local_review_email=1`.
   See [[feedback_local_sendforreview_sends_real_emails]].
8. **Max 2 blasts/week, Mon/Thu 08:00 SGT** — Blastguard enforces it. All time
   math uses `Blastguard::nowLocal()` (Magento forces PHP to UTC — see
   [[feedback_mysql_utc_php_sgt_time_mismatch]]).
9. **Admin day-by-day plan ("Monday: course X + bullets, Tuesday: …")** — on the SG
   prod web container run `createProposal($pid, $brief)` → `setSlotOverride($nid,
   <day 08:00 SGT>)` → `sendForReview($nid)` per day (pin EVERY day, not just the
   off-cadence one). Brief: free perks / audience lines go in the HOOK (outcomes
   exclude perks), and quote each bullet's phrase EXACTLY — `qaGate` splits briefs
   atomically and fails a merged phrase ("social media and video marketing" ≠
   "social media marketing", #89 2026-11-14). **Never put the slot or "admin
   request" in the brief** (it goes in `setSlotOverride`'s `$by`): QA makes it a
   requirement and the repair pass prints it into the hook (#92, 2026-11-27). Run
   `qaGate($nid)` (no email) and read the checks before `sendForReview`.

10. **Readable with every background stripped.** The Gmail connector (approval emails) and some clients
   drop CSS backgrounds. Never put white or pale text, or a white-text button, on a dark panel. Use a white
   body with dark text. A tint is decorative only: set it with `bgcolor` plus `background-color` (never the
   `background:` shorthand), give it a border, and keep its text dark. Buttons are outlined. Before any
   approval email, render once normally and once with backgrounds regexed out, and attach the stripped
   render. (The ad-hoc SFEC "Funding Update" was rejected as "not visible", 2026-11-30.)

11. **CASL courses render as WSQ (renderer gap, open since 2026-11-07).** `is_wsq` is true for every TGS-
   SKU, so a CASL flyer's pill, certificate line, funding steps, fee card, subject and preheader say
   WSQ / Statement of Attainment. Sequence: `regenerateCopy($pid, $brief)` with "CASL, NOT WSQ: never write
   WSQ" in the brief → `createProposal($pid, '')` (no brief, so the QA repair cannot re-render over the
   patch) → `setSlotOverride` → patch the row (`strtr` body: `WSQ &middot; SkillsFuture Funded`→`CASL &middot; Up to 70% Funded`,
   `WSQ Statement of Attainment`→`certificate from Tertiary Infotech Academy`, `WSQ funding is deducted` /
   `Less WSQ funding` / `50% WSQ funding`→CASL, `SkillsFuture / WSQ funding`→`CASL funding`; subject
   `up to 70% SkillsFuture funded`→`up to 70% CASL funded`; preview `SkillsFuture/WSQ funding`→`CASL funding`)
   → assert `substr_count($body,'WSQ') === 0` → render to PNG → `sendForReview`. "Request changes" re-renders
   and brings WSQ back. (#87 2026-11-07; #97/#98 2026-12-06.)

12. **Hand-built funding blasts (SFEC etc.): fact-check against SWDA's own pack, then reserve the slot.**
   Facts come from SWDA's primary docs (SFEC: `file.go.gov.sg/sfec-faq-employer.pdf` + `go.gov.sg/sfecv2-terms-and-conditions`),
   not training-provider blogs or OurWorkforce's legacy "EIS Supporting Period / After SFEC 90%" text. Employer-sponsored
   fee tables use **70% / 90%** (non-SME / SME or SC 40+); 50% is the self-sponsored rate. GST = 9% of the full fee. Check
   every run date against the course's Course Date option. Send it to the admin for review first (`[Approval needed]`
   Gmail email, campaign left as a DRAFT; a self-sent email lands in Sent only, so add the `INBOX`+`UNREAD`+`IMPORTANT` labels with `label_message` and confirm it shows under `in:inbox`); only after approval, book the campaign in MailerLite, confirm `status=ready` and no
   `warnings`, then INSERT a `mmd_marketing_blast_log` row (`newsletter_id` NULL, real `blasted_at`) so the Sun/Wed
   slot-cover job and the 2/week cap see the day as taken. To bump a pending flyer, `JSON_SET` its `_slot_override`.

13. **Ad-hoc flyer pre-send check (patch the row, re-run `qaCheck`, store `_qa.body_md5`, then `sendForReview`).**
   (a) Every intake on the flyer must be a date the course page sells; a date the admin names that the
   page lacks gets flagged before approval (19/20 Dec on TGS-2026061312 was not bookable). (b) The hero
   hook is cut mid-word ("after the co…") when a brief has many points: replace it with a hand-written
   hook. (c) TGS- intakes print 9:00am: patch to the course's real time. (d) The AI-subscription band says
   "keep building your agents" on every course and never says it is redeemed after the course: patch it.
   (e) Compare each intake's START date with the full Course Date label and the LMS run status (a Cancelled run
   still shows). A row patch fixes the email only: the LinkedIn / Facebook post fired by Approve rebuilds its
   dates from `courseData()`, so print `_defaultCommentary()` too and fix the code or data before approval.
   (f) A selling point the admin names that is not in the deck, LG or course page gets flagged before approval.
   Render to PNG and look before sending. (#101/#102, 2026-12-11; #105/#106, 2026-12-25.)

## Copy philosophy — make the pitch appealing

- **Benefit-driven, pain-point-led, plain English.** Each line is a tangible
  result the reader can picture, not a feature or a buzzword. "Ship your first
  useful tool before lunch," not "Module 3: Tool Use."
- **Funnel, not brochure.** Hero hook → value stack (outcomes) → funding offer →
  intakes → CTA. The price/value story lands early.
- **Specific > clever.** Name the real thing the course unlocks (webhooks, RAG,
  deployment) — specificity is what converts a technical buyer.
- **Vary the frames.** The topic-reframing frames rotate so lines don't read
  as a template.

## Writing the value stack — pitch, not syllabus (admin rule 2026-11-02)

The "What you'll walk out able to do" list and the learning journey are a **sales
pitch**. The admin rejected a version whose lines read `Topic 1: compare Meta
Muse, ...` as boring. The rules (also baked into the `regenerateCopy()` prompt):

- **Promise first, proof second.** Each outcome = a result the reader wants,
  then the tool that delivers it: "Hand your Monday reports to an agent that
  writes and sends them while you sleep (Hermes scheduled runs)".
- **Never label by syllabus.** No line starts with "Topic N", "Module", "Day N",
  "Learn", "Understand", "Explore", "Overview". The sanitiser strips a leading
  `Topic N:` anyway, but write it right.
- **Reader's language**: you/your, active verbs, one vivid picture per line (a
  task, a document, an hour of the week, a client).
- **Exact product names** from the course content; never adopt a misspelling
  from feedback text (#82 shipped "OpenAI Muse" for "OpenAI Dots").
- **Perks, funding, ratings, prices are not outcomes** — they have their own
  bands (hero pill, funding strip, social-proof band).
- **Journey steps are achievements** ("By lunch your first agent answers from
  your own documents"), not lecture titles.

**Data bands switched on by a brief** (stored per SKU in `design_refinements`, filled
from stored data, never from AI copy): social proof (`detectSocialProofRequest`;
website rating/reviews/quotes + the TRAQOM rating from `newsletter/sf_ratings`) and
**Meet your trainer** (`detectTrainerRequest`: trainer / instructor / LinkedIn /
GitHub; profile from `newsletter/trainer_profiles`, JSON keyed by SKU: name, title,
credentials[], bio, linkedin, github, photo = a media/ path such as
wysiwyg/trainers/alfred-ang.jpg, committed, or an https URL). To change a flyer that is already
booked, rebook the same HTML (cancel + createAndSchedule, then Reach mirrorBooking) rather than a
change request, which rewrites the AI copy. A brief asking for a trainer whose SKU has no
stored profile shows nothing: add the profile first. Refresh `sf_ratings` from
MySkillsFuture before a brief that asks for the TRAQOM rating.

Fix the PROMPT when the copy style is wrong (`Helper/Flyer.php::regenerateCopy`),
not the generated text — a hand edit is overwritten by the next regeneration.

## Copy is AI-GENERATED, not templated (the core mechanism)

`Flyer.php::regenerateCopy($productId, $feedback)` is the generator. It builds a
prompt from **(a)** the course's own content (title, SKU, WSQ flag, duration,
short description, parsed syllabus topics), **(b)** the manager's change-request
feedback, and **(c)** the post-blast design learnings (the winning subject
patterns), then calls `mmd_rolemanager/aiSeo::invokeClaude()` and asks for strict
JSON: `{ hook, outcomes[5], journey[{label,do}] }`. The result is persisted into a
per-SKU **design refinements** store (`core_config
mmd_marketing/newsletter/design_refinements`, JSON keyed by SKU), which
`_mergedPitch()` overlays on top of the curated code so `render()` picks it up on
the next call — **no redeploy** to change a course's copy.

**When it regenerates:**
- **Change-request (feedback present) → ALWAYS regenerates.** This is what makes
  a rework differ from the rejected version. `regenerateOnChanges()` calls
  `regenerateCopy($pid, $row['review_feedback'])` *before* rendering.
- **Fresh proposal (no feedback) → reuses** the SKU's existing AI copy if present
  (no API burn); generates once if not. `createProposal()` calls
  `regenerateCopy($pid, '')`.

**Fallback order** when Claude is unavailable (returns null — never a crash):
1. **AI-generated** copy for the SKU (primary) →
2. **Curated** pitch `_curatedPitch()` (hand-written seed / safety net) →
3. **Reframed** from the course's own parsed topics →
4. **Generic** benefit frame (last resort — treat its appearance as a defect to fix).

`_curatedPitch()` is now a **fallback seed**, not the primary path. Keep a curated
entry for flagship courses so a Claude outage still yields course-specific copy,
but the live copy should be the AI-generated refinement. Curated seeds exist for
`TGS-2025052468` (Claude Code), `TGS-2023035977` (n8n), `TGS-2020505042` (React).

**The learning journey** (`journey` field, rendered as a numbered timeline): each
step is `[label, what-you-do]` — for a multi-day course label them `Day 1 · AM`
etc. (day count = duration ÷ 8h). Concrete "here's what you'll build in this
block", never abstract.

**Anthropic credential note:** prod's key is an `sk-ant-oat…` OAuth token, so
`invokeClaude()` uses the `claude` CLI path (the `sk-ant-api…` direct-API path is
skipped for OAuth tokens). Same client the Blog autoblog cron uses; if the CLI is
down, generation falls back to the curated seed.

## Colour + logo variation

- **Accent palette** per curated course: `array($solid, $lightBg, $lightBorder)`.
  Threaded through the whole flyer (`$accent/$accentBg/$accentBr` in `render()`).
  Default is brand blue `#2563eb / #eaf0fe / #c7d7fe`. Pick a colour that reads
  as the course's own identity (Claude terracotta `#c2410c`, n8n pink `#ea4b71`).
- **Logo** — set `'logo' => '<mark>'` to render an email-safe white pill with the
  mark in the accent colour (no hosted image needed — data-URI/remote images are
  unreliable in Gmail). For a real raster logo, host it in `media/` or R2 and
  extend the render to `<img>` it; a text badge is the safe default.

## The improvement loop (goal: max open + click rate)

The pipeline is a closed learning loop:

```
manager feedback ─┐
course content ───┼─► regenerateCopy (Claude) ──► render ──► approve ──►
design learnings ─┘        │
   MailerLite blast ──► syncBlasts/webhook capture ──► analyseBlast ──►
   designLearnings log ──► (feeds) regenerateCopy of the NEXT design
```

- **Generator** (`regenerateCopy($pid, $feedback)`): the render-time step that
  turns course content + manager feedback + learnings into fresh copy (above).
- **Pre-design hook** (`preDesignHook($pid)`, runs inside `createProposal`):
  reads the accumulated learnings and surfaces the best past open-rate subject as
  the bar to beat; logs the recommendation.
- **Post-blast hook** (`analyseBlast($id, $stats)`, runs when a blast is
  captured): compares this blast's open/click rate against the running average
  of all prior blasts, tags it **win / mixed / loss**, and appends a structured
  entry (subject, course, WSQ, accent, curated?, rates, verdict) to
  `mmd_marketing/newsletter/design_learnings` (JSON, last 24).
- **Applying learnings each cycle** (what YOU do when designing the next one):
  1. Read `designLearnings()` (or the "Recent blasts" dashboard).
  2. Rank by open rate, then click rate. Prefer same funding type (WSQ vs not).
  3. Adopt the **winners'** patterns — subject formula, hook angle, accent,
     pitch structure — into the next curated pitch. Retire **loss** patterns.
  4. Every new design should aim to beat the best past open + click rate.

**Reading the numbers:** open rate is driven by the **subject + preheader**
(optimise those first); click rate + click-to-open by the **hook, offer and
CTA**. A high open / low click blast = the subject worked but the body didn't —
tighten the value stack and CTA. Low open = rework the subject.

## Anti-patterns

- **Don't hard-code course copy as a template.** Copy is AI-generated per course
  from its own content + manager feedback + learnings (`regenerateCopy`). A
  hand-written pitch is only a fallback seed, never the live copy.
- **Don't re-send a design after a change-request without regenerating from the
  feedback.** If the manager rejected it, the next email MUST be visibly
  different and MUST address what they said.
- Don't hand-write a bespoke `<style>`/layout per course — vary via accent/logo/
  copy, keep one renderer.
- Don't add a design lever the post-blast hook can't see (subject, course, WSQ,
  accent, curated) — if you can't measure it, you can't learn from it.
- Don't chase a single blast's noise; act on patterns across several.
- Don't bypass the caps or the approval gate to "just send" a design.
