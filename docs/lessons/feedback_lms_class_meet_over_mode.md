---
name: A saved class meeting link takes precedence over delivery mode
description: Both participant LMS cards must show a saved class room even when the class is marked Physical.
type: feedback
---

Check for a saved class link before using delivery mode for an empty-state
message. Physical classes can have a Meet room. Syncing that room into MMS does
not make it visible if the trainer/learner templates still show unconditional N/A.

On 4 December 2026, live class C004128 had its own Meet link but was marked
Physical, so both participant cards hid it. Both cards now reserve Physical N/A
for classes whose own link is empty. When an exact class row is selected, use
that row's link even when empty; never fill it from the course-wide room.

Implementation: `dashboard/index.phtml`, shared `$_vtLink` read and the trainer
and learner `google-meet` cards. Verify both roles with authenticated isolated
requests, including multiple modes and a course-wide fallback trap.
