# Non-WSQ class emails to learners

`MMD_RoleManager_Model_ClassLearnerMail`, cron `mmd_rolemanager_class_learner_mail`, daily 10:00 SGT
(Magento cron runs in store time). SG production only: the job does nothing on MY/GH and never mails
learners from a localhost copy of the SG database. Kill switch: `mmd/class_learner_mail/enabled = 0`.

## Which classes

Non-WSQ classes (course SKU `C` + digit) that are **CONFIRMED**:

- a trainer is assigned (`trainer_user_id`, `trainer_option_id`, or the TMS handover trainer), and the
  class is not cancelled: `MMD_MobileApi_Helper_ClassDrive::isConfirmed`, the class page's rule;
- at least one learner is registered (`course_run_enrolments`, the class's own trainer excluded).

## Which emails

| Email | When | Content |
|---|---|---|
| Final Class Confirmation: `<course>` on `<date>` | class starts 1 to 7 days ahead | the WSQ confirmation layout without SWDA funding, TRAQOM and SkillsFuture Credit: class card, venue (academy MRT / parking / entry) or Google Meet, course materials, course fee, what to bring |
| Welcome to TIA LMS - `<course>` | class starts 1 to 3 days ahead | sign in by OTP, self-register with the Class No, TC LMS SG app |

One email per class per email type (user rule 13 December 2026): from `sales@tertiarycourses.com.sg`
("Tertiary Infotech Academy"; the job refuses to send if the site Gmail account is anything else), to
`support@tertiaryinfotech.com`, cc `danny@tertiaryinfotech.com`, every learner in Bcc.
`mmd_class_learner_mail` records each email per learner per class start date: it goes once, a learner
registered later or a class confirmed late is caught up at the next run in a new email Bcc'd to them,
a rescheduled class gets fresh emails, and a failed email is retried at the next two runs.

## Learners from Google Calendar

Before sending, the job reads the guests of each class's calendar events (`course_runs.gcal_event_id`
and `mmd_calendar_event_link`, site calendar) for every non-cancelled C-class in the 7-day window.
A guest who is not on the roster is registered on the site through `MMD_RoleManager_Helper_Enrol`
(learner account + roster row, the `/lmslogin` self-registration path) and logged in
`mmd_class_calendar_learner`. Skipped: the organiser and the calendar itself, rooms, declined guests,
our staff domains, anyone with a staff role in MMS (trainer, admin, ...) and the class's trainer.
The name is the guest's calendar display name, else one made from the email.

## Check-in

`MMD_Attendance_Helper_Data::publicCheckIn` (QR check-in) now also puts the learner's details on the
learner account: an account for a registered learner who has none (guest checkout), the typed name in
place of a name made from the email by the calendar import, and the phone on the dashboard account
(`admin_user.tel`) and the app profile (`mmd_mobile_profile.phone`). Walk-ins were already registered.

## Run by hand

    php scripts/maintenance/class-learner-mail.php --dry-run [--run=RUN_ID] [--today=YYYY-MM-DD]
    php scripts/maintenance/class-learner-mail.php --preview-to=you@example.com [--run=RUN_ID]
    php scripts/maintenance/class-learner-mail.php --send            # SG prod, as www-data

`--dry-run` changes nothing. `--preview-to` sends the selected classes' emails to one address with a
`[PREVIEW]` subject, registers nobody and records nothing. Log: `var/log/class-learner-mail.log`.

## Overlap with lms-tms

lms-tms can also mail MMS C-classes: its start-day courseware email (`runMmsCourseware`, when
`training_provider.mms_courseware_enabled` is on) and its course confirmation jobs for C-code runs it
holds. Owner decision (12 Dec 2026): ai-mms is the only sender of these emails for C-classes, so
keep those lms-tms emails off for C-classes, or learners get two.
