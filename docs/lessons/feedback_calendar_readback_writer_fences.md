---
name: Separate Calendar read-back from writer ownership fences
description: LMS ownership prevents native Calendar writes but must not disable refreshing MMS class links.
type: feedback
---

The native Calendar job's LMS ownership guard returns before its writer runs.
Run the read-only Calendar-to-MMS refresh before that guard; preserve the writer
guard and existing Google scopes. A scheduled cron declaration alone proves
neither current execution nor credential availability. Verify both on the server.

Do not use the writer's empty-event, empty-link, 60-day or delivery-mode filters
for read-back. Paginate Google events and revisit existing class links. Match
stable per-class identities, preserve MMS schedule/venue, and compare old field
values when writing so a concurrent import or administrator edit wins.

Implemented in `RoleManager/Model/Cron/GoogleCalendarRefresh.php` and called by
`GoogleCalendarSync::run`. Verified on isolated MMS records on 4 December 2026.
