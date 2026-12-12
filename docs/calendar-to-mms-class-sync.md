# Direct Calendar to MMS class sync

Implemented locally on 10 December 2026. Production activation and the live pilot
comparison have not been performed. The existing 15-minute MMS Calendar cron
invokes the new reader; its schedule is unchanged. The new mode defaults off.

## Ownership and inputs

For the enabled Singapore C-code scope, Calendar supplies individual session
dates/times, location, delivery mode and meeting links. Existing MMS products,
course names, class IDs, applicant registrations, attendance, courseware and
native feedback remain in MMS. Calendar guests are not learner registrations.
No TMS API or Master List UUID is needed by this reader. (Since 12 December 2026 the
separate non-WSQ class email job registers learner guests of upcoming C-classes; see
class-learner-emails.md. This reader itself still never registers guests.)

Use an event description such as:

    Course Code: C1063
    MMS Class ID: C004128

For a new class without an MMS ID, give every separate session event the same
stable class key:

    Course Code: C1063
    Class Key: POWER-AUTOMATE-2026-12-A

The class key identifies one run, not the whole catalogue course. Alternatively,
one single-day event or one finite recurring series has its own stable Google
event identity. The registered Add Orders script's bare-code descriptions and
the older MMS writer's Course: Title (C1063) format are also understood.
Distinct courses are never grouped by title or a short gap between dates.
Delivery tags HYBRID, VIRTUAL/ONLINE/ZOOM and PHYSICAL/CLASSROOM select the mode.
Without a tag, the existing MMS mode is retained; a new class defaults to Physical.
An unresolved Meet link does not erase a stored class link.

The importer uses a saved event mapping, an explicit MMS ID, or a saved class key.
On first adoption it requires one matching MMS product and full date range.
Multiple matches require an explicit MMS ID. If none exists, it creates one
course_runs row using the existing C###### allocator. Subsequent date changes keep
the run ID, class ID and roster. Native order materialisation reuses that run for
later bookings matching its current course and full dates.

Recurring instances are expanded with pagination, retaining actual gaps. Series
must have a finite COUNT or UNTIL and at most 366 instances. A timed event spanning
multiple days or an all-day event requires explicit per-day timed sessions.
Modified instances returned alongside their parent are processed through that
parent once. Exact saved occurrence references and consistent MMS Class IDs on
the instances can identify the run even when the parent has only a course code.
An unlinked cancelled event is not adopted as a new class; cancelled saved roots,
saved occurrences and owned Class Keys still hold their class for review.
Missing/cancelled sessions, contradictory identifiers, overlaps, concurrent MMS
edits and attendance-sensitive changes are held for review. Native attendance
without a verified session mapping blocks first adoption. Existing imported session
keys are retained when their exact date/time tuple is unchanged.

## Trainer lookup

Keep any existing trainer_user_id or trainer_option_id. Only when both are empty:

1. Read attendees from the exact linked class sessions.
2. Exclude organizers, the Calendar owner, resource guests and declined guests.
3. Match normalized emails against active MMS admin_user accounts with the trainer
   role. All matching attendees must resolve to exactly one account.
4. Assign that account. No account is created from a guest email and no TMS trainer
   lookup is made for the enabled course scope.

Zero or multiple matches, inactive accounts, or an omitted attendee list leave the
trainer empty and produce a review warning. The schedule can still synchronize.
Changing/removing attendees never clears or replaces an existing trainer.

## Storage and operator evidence

The migration adds integration metadata, not another class or registration table:
mmd_calendar_run_link stores ownership and the session projection for an existing
run_id; mmd_calendar_event_link stores exact Google references; the receipt table
stores the latest outcome for each identity, including unresolved events.
Class Details shows the Calendar source, status, saved sessions, last successful
read and review messages. The preview CLI lists unresolved, unbound events.

The reader only makes Google GET requests. It sends no invitations or mail.
MMS's existing Calendar writer and link-only reader defer to the enabled scope or
persisted ownership. TMS snapshot imports reject the enabled scope, and continue
to reject adopted runs when the reader is paused. Historical TMS links are retained.
Adopting legacy inactive/foreign-owner/multiple-trainer classes requires review.
Calendar-owned classes use Calendar sessions and native MMS feedback/access.

## Deploy and pilot sequence

Deploy the reviewed MMS and TMS changes with new settings off. Run the real
migrations/apply.php runner. Start with one course, for example C1063.
Use existing server-side Magento configuration handling; credentials stay in
the existing delegated Calendar connection.

| MMS setting | Preview | Apply pilot |
|---|---|---|
| mmd/gcal_import/enabled | 1 | 1 |
| mmd/gcal_import/apply_enabled | 0 | 1 |
| mmd/gcal_import/website_id | verified SG website ID | same |
| mmd/gcal_import/course_allowlist | C1063 | C1063 |

Run php scripts/maintenance/sync-calendar-class-runs.php for a preview; --run=N
limits changes to one already resolved MMS run. Preview neither claims ownership
nor changes class records or receipts. The cron also previews until apply_enabled
is set. An explicit --apply requires that setting.

Review proposed create/adopt actions, complete multi-day grouping, trainer matches
and holds. Reconcile TMS-only learners into MMS registrations, and confirm MMS
courseware, feedback, access and current applicant counts before cutover.
Calendar guests cannot recover TMS-only registrations.

For the approved pilot, set apply_enabled=1 and run the explicit CLI --apply
or let the existing cron run. Then set TMS MMS_CALENDAR_OWNED_COURSES=C1063 and
restart TMS. This environment scope works even when the older handover settings
are database-backed. It stops new TMS snapshots, cancels queued jobs, prevents
reverse registration copies, suppresses old handover access outbox sends, skips
new Master List imports for explicitly identified events, and stops attendee
lookups for identified MMS-owned Master List classes. Existing Master List rows
are retained as history. Funded TGS operations are outside this scope.

Verify the run ID/class ID, all sessions, trainer and applicants in MMS after
two cycles and a controlled Calendar edit. Check dated cron execution and receipts,
not only XML schedules. Expand to more codes, then C*, after reviewing previews.
The scope is per SG instance; a C-prefix alone is not a country identifier.

To pause, set apply_enabled=0 or enabled=0. Persisted run ownership still prevents
TMS/Calendar writers reclaiming it. Restoring TMS ownership needs an explicit
reviewed migration; removing a flag does not automatically reverse it.

## Source observations and verification

On 10 December the TMS HTTPS source tool reported 23/23 saved Google projects.
Add Orders to Calendar project
1asgHHBNg9nyJqtLavNdzVuUP2pkjKvbzhcmOKq6NnQj8btHBvSPMOFTY was explicitly refreshed;
hash 2bdffbcafcdcac81123a6754799e2d3617515a14aa989e98a3a9d45d276d1440.
Code.gs lines 250/294 create recurring/single events with a bare course-code
description; line 4 uses sales@tertiarycourses.com.sg. CodeSweepByDate.gs lines
190/229 do the same. Refresh executes no business function.
The trigger response is not_connected with checkedAt=null. Its saved UI evidence
records detectNewOrders every 30 minutes on 5 November; current trigger enablement
and dated production executions remain unverified. No Apps Script source, trigger,
deployment or business function was changed.

Google API parameter reference:
https://developers.google.com/workspace/calendar/api/v3/reference/events/list

The guarded scripts/tests/calendar-run-sync.php uses the real MMS/MySQL model,
the real migration runner and synthetic Google pages. It covers create/adopt,
replay, booking reuse, reschedule, trainer outcomes, recurrence, missing/cancelled
sessions, attendance, concurrency, preview and persisted TMS fences. Also run
google-calendar-refresh.php, class-details.php and tms-masterlist-integration.php
in the isolated handover fixture. Run the TMS ownership, source, access, contract
and trainer fallback tests plus the API authentication check.

Cutover preflight on 10 December found an old cancelled duplicate of C004128 and
MMS class identifiers present only on the live recurring overrides. The importer
correction passed 45 direct Calendar/MMS checks, including initial adoption,
duplicate overrides, unlinked cancelled duplicates, current-series cancellations
and conflicting occurrence identities. The existing 972 reader checks, 19 class
details checks, protected HTTP route and PHP lint also passed. These are local
checks; production preview, activation and dated execution receipts are recorded
separately during the operational cutover.

Release preparation against current main: 37 direct checks, 972 Calendar-reader
checks, 19 class-details checks and 29 mirror checks passed on a fresh disposable
database. The protected class route returned HTTP 200 without a fatal error;
the actual class page was rendered by the class-details test. Container PHP lint,
the real migration runner and replay passed. TMS's clean release checkout passed
30 focused tests and its production compilation. A full diagnostic comparison
found the same 88 TypeScript diagnostics on current main and the release, with
no new diagnostics. The earlier memory limit below applied to the older working
checkout containing scratch work. Preview/apply settings remain off by default.

Local verification on 10 December: 35 direct Calendar/MMS checks, 972 existing
Calendar-reader checks, 19 class-details checks and 27 existing mirror checks
passed in the isolated MySQL fixture. The real migration runner applied the new
migration and a subsequent replay had no pending files. All 13 touched PHP/PHTML
files passed container lint. The TMS focused suite passed 30 tests and API auth
coverage passed for 667 routes. Full TMS TypeScript validation remains unverified:
the default heap exhausted memory; the 8 GB retry was stopped after reaching
approximately 9 GB process memory without completing. No release build or
production pilot comparison has been claimed.
