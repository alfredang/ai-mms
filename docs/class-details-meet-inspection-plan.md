# MMS Class Details page — simplified plan

Updated: 4 December 2026, Singapore time.
Status: implemented on 4 December 2026; released through the MMS main branch.
This replaces the earlier automation and verification proposal.

## Purpose

Create a read-only Admin page, similar to the TMS Class Details screenshot,
showing information already recorded in MMS for one specific class.

## Navigation

Admin → Class Management → Classes → All Classes → View Class Details.

Add a details action and retain the existing View roster action. Identify the
class by its exact course_runs.run_id, not only its course/product ID. Include
Back to List and preserve the list filters and page.

## Information to display

| Section | Existing MMS information |
| --- | --- |
| Basic Class Information | Class ID, course title, course code, country/store |
| Class Status & Type | Recorded status, training mode, venue |
| Schedule / Sessions | Start/end dates, times and recorded session details |
| Virtual Meeting | Stored meeting link for this class, with Open and Copy actions |
| Google Calendar | Recorded Calendar event references and event links where available |
| Trainers | Assigned trainers, contact details and recorded invitation status |
| Learners | Existing roster, learner count and registration/enrolment status |
| Course Resources | Existing courseware/material links |

Use existing native MMS and imported TMS records. Display recorded class/session
meeting links without substituting a course-wide meeting URL. Show an em dash
for empty fields. Do not check whether links exist, work, match or are current.

## Implementation steps

1. Add a read-only details route to the existing Classes controller, with a
   separate block/read model and rolemanager/class-details.phtml template.
2. Load the exact class and its existing sessions, trainers, learners, resources
   and Calendar references. Retain existing Admin/Training Provider permissions
   and site/provider access boundaries.
3. Add View Class Details to All/Ongoing/Upcoming/Completed Classes. Arrange the
   page in simple information cards, similar to the TMS screenshot.
4. Verify local page rendering, correct class selection, empty fields and access
   restrictions. Run PHP lint, block-instantiation and authenticated route checks.

## Scope

This is an information view only. No automation changes, Google API calls,
meeting generation, link validation, missing-link warnings, synchronization
changes, invitation changes, emails or trainer/learner screen changes.
No database migration is expected.

## Completion

Admin can open an existing C-code class and inspect its recorded MMS information
on one page without switching roles or entering an edit form.

## Implementation notes

- The class title and Details action in each class-list bucket open the exact
  run through `adminhtml/classes/view/run_id/<id>`; View roster remains separate.
- `RoleManager/Model/ClassDetails.php` reads existing records. The dedicated
  block/template renders the page without modifying dashboard or automation code.
- Back to List retains bucket, page, search and state filter. Empty values show
  an em dash, and Physical classes also show their stored meeting link.
- Added `scripts/tests/class-details.php` for isolated synthetic record/rendering
  checks. Desktop/mobile browser acceptance covers exact class/roster selection,
  copied links, imported sessions, empty fields, return navigation and access.
- No migration, Google request, meeting repair, invitation or email is added.
