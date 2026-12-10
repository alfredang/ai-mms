# MMS class Calendar read-back

The optional [direct class sync](calendar-to-mms-class-sync.md) extends this reader
for an explicitly configured SG C-code scope. It defaults off pending the pilot.

The existing `mmd_rolemanager_gcal_sync` job keeps its `*/15 * * * *` schedule.
Before its existing Calendar writer, it now reads saved Calendar events into MMS
through `GoogleCalendarRefresh`. The writer's LMS ownership fences stay intact;
those fences do not disable the new read-back.

The read-back revisits all MMS class delivery modes, including Physical, Virtual
and Hybrid, past classes and classes beyond the writer's 60-day window. It follows
every Calendar result page and has no 25-class limit. It updates only
`course_runs.gcal_event_id` and a successfully resolved `course_runs.virtual_link`.
Dates, times, venue, mode, trainers, roster and course resources stay unchanged.
Existing stored links can be refreshed; no course-wide room is substituted.

Match by a saved event reference or explicit MMS Class ID. Older code-only events
need a unique course/start-day/start-time match. Conflicting class identities,
shared event bindings, ambiguous rooms, cancelled events and concurrent MMS edits
are held. An absent or pending Meet does not erase a stored link. Imported classes
use their mapped Calendar; inactive or foreign-provider imports are excluded.
The refresh only sends GET requests to Google and sends no invitations or mail.

The reader reuses the existing delegated Calendar credentials and kill switch.
`gcal-sync.log` records inspected/updated counts. The server-only command
`php scripts/maintenance/refresh-class-calendar-links.php` reports credential
presence and dated cron evidence without printing secrets. `--refresh` explicitly
runs this MMS read-back once; it does not run the Calendar writer.

## Inspection evidence, 4 December 2026

- MMS baseline `1450bedf`: `GoogleCalendarSync::sync` selected at most 25 upcoming
  classes without an event ID. `_syncRun` copied a link only when the class was
  non-Physical and the saved link was empty. Config XML schedules every 15 minutes;
  a schedule declaration alone does not prove cron execution.
- Registered Google source coverage: 23/23 saved projects, no missing snapshots.
  `Add Orders to Calendar`, project
  `1asgHHBNg9nyJqtLavNdzVuUP2pkjKvbzhcmOKq6NnQj8btHBvSPMOFTY`, refreshed 4 December at 14:06 SGT:
  `Code` lines 250 and 294 create course-code-described Calendar events;
  hash `2bdffbcafcdcac81123a6754799e2d3617515a14aa989e98a3a9d45d276d1440`.
  Its trigger API reported `not_connected`; the dated 5 November UI observation
  records `detectNewOrders` every 30 minutes, not proof of current execution.
- `Google Meet Details to Learners V2`, project
  `1vypatsYtSwqZdbfdKPxAsFJbuG7-ugMr0TEXtTfWSrggCb6e2Zf0-tMw`, refreshed 4 December at 14:14 SGT;
  hash `b163b2c8c38d7251d663cb50806f0642181738d60877e25f0e2ff28a6eecce74`.
  `sendGmeet_to_trainees.gs`, `sendZoomDetails_sales`, lines 21–23 filters delivery
  to ZOOM/VIRTUAL titles; this does not restrict the new MMS read-back.
  This is a delivery implementation, not the MMS cron owner. No Google project,
  trigger or deployment is modified by this change.
- Native TMS `374acbf0`, `lib/calendar/courseInfoRefresh.ts` and
  `courseInfoDescription.ts` describe Calendar/MMS class identities and a
  first-session Meet shared within a class. This change preserves those writers.

## Validation

`scripts/tests/google-calendar-refresh.php` uses guarded isolated MySQL records
and fake Google pages. Coverage includes every mode, 33 classes, past/future
dates, stale links, pagination, imported Calendar references, protected MMS fields,
dry run, replay, conflicting identities, pending/cancelled events and concurrent
administrator edits. No production Google functions are invoked for testing.
