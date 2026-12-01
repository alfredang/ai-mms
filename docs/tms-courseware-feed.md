# LMS courseware feed

`GET /courses/api_tms_courseware?start_date=YYYY-MM-DD&limit=100&cursor=0` returns non-funded classes starting on that exact date from the same class and roster tables used by MMS Classes. Optional `run_id` selects one class for a pre-dispatch eligibility refresh.

The route requires the enabled existing `mmd/tms_handover` integration and its `X-API-Key`. It checks the configured Singapore website and canonical participant origin. It does not accept the LMS operator session token or an arbitrary agent credential.

Responses include provider/site identity, Singapore timezone, source `mms`, date, generated time, a class list and a numeric `next_cursor` or null. Each class includes the stable numeric run ID, human class ID, linked product SKU/title, dates, optional times/mode/meeting link, current learner names/emails, material availability/warnings and the canonical learner login entry. The SKU supplies course classification; human class IDs are never treated as product codes. Imported and native classes have the same recipient-selection rules.

Pagination follows increasing run IDs and has a maximum page size of 100. Pending classes and empty rosters are returned. The query does not require a trainer, LMS enrolment, successful imported mapping, payment status or enabled storefront sales options. Only the first start date qualifies; later days of multi-day courses do not.

The current Classes model has no separate cancellation field used by its grid query; Pending means no assigned trainer. The feed therefore does not invent cancellation from trainer/invitation/payment fields. A deleted class or a learner removed from `course_run_enrolments` is absent on the next read.

The read operation makes no account, registration, roster or mail changes. Class deep links are null because the current imported-class access helper has additional gates that do not apply to every native class. The established learner login entry remains available with the human class ID for self-registration guidance. Material availability is based on saved learner material links, not a live Google Drive permission check.

Deploy this route before enabling the LMS MMS courseware source switch. The LMS remains the sender using its existing saved Courseware and Attendance Taking template. Existing Google Calendar sending is not changed by this endpoint.

Use `scripts/tests/docker-compose.courseware.yml` and `scripts/tests/tms-courseware-feed.php` for the isolated database and real HTTP regressions. The fixture has no production credentials and verifies 103 Pending classes, complete cursor traversal, native roster email retrieval, exact-run refresh, first-day selection, model/route loading, authentication and read-only roster behaviour. Run the real migration runner twice after the fixture's existing migration preparation. No new MMS migration is required.
