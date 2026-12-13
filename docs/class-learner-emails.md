# Non-WSQ class emails to learners

`MMD_RoleManager_Model_ClassLearnerMail`, cron `mmd_rolemanager_class_learner_mail`, daily 10:00 store
time (Magento cron runs in store time: SGT on SG and MY, GMT on GH). Runs on SG, MY and GH since
13 Dec 2026, each site for its own classes, and only on the site's own live domain: it never mails
learners from a localhost copy of a database. Kill switch: `mmd/class_learner_mail/enabled = 0`.

## Which classes

Non-WSQ classes (course SKU `C` + digit) that are **CONFIRMED**, on SG, MY and GH. WSQ and other funded
courses (TGS-) get their confirmation, welcome and certificate emails from ai-lms-tms, never from ai-mms:

- a trainer is assigned (`trainer_user_id`, `trainer_option_id`, or the TMS handover trainer), and the
  class is not cancelled: `MMD_MobileApi_Helper_ClassDrive::isConfirmed`, the class page's rule;
- at least one learner is registered (`course_run_enrolments`, the class's own trainer excluded).

## Which emails

| Email | When | Content |
|---|---|---|
| Final Class Confirmation: `<course>` on `<date>` | class starts 1 to 7 days ahead | the WSQ confirmation layout without SWDA funding, TRAQOM and SkillsFuture Credit: class card, venue (academy MRT / parking / entry) or Google Meet, course materials, course fee, what to bring |
| Welcome to TIA LMS - `<course>` (TC LMS on MY/GH) | class starts 1 to 3 days ahead | sign in by OTP, self-register with the Class No, the site's TC LMS app |

Subject and body are editable on **System > Email Templates**: "Non-WSQ Final Class Confirmation (7
days before)" and "Non-WSQ Welcome to LMS (3 days before)" (migration 1998). Site values (brand, LMS
name, login page, app links, phone, enquiry email, sign-off) are template variables filled by
`ClassLearnerMail::site()` / `variables()`; the locale files `app/locale/en_US/template/email/mmd/class_*.html`
are the fallback when a row is missing. Use **Send Test Email** on the template page to try an edit
with the next class's data.

| Site | From (site Gmail account; refuses any other) | To | Brand / LMS | Phone, enquiry email |
|---|---|---|---|---|
| SG | `sales@tertiarycourses.com.sg` | `support@tertiaryinfotech.com` | Tertiary Infotech Academy / TIA LMS | 6100 0613, enquiry@tertiaryinfotech.com |
| MY | `sales@tertiarycourses.com.my` | `saeid@tertiarycourses.com.my` | Tertiary Courses Malaysia / TC LMS | store phone, store sales email |
| GH | `siraj@tertiarycourses.com.gh` | `siraj@tertiarycourses.com.gh` | Tertiary Courses Ghana / TC LMS | store phone, store sales email |

One email per class per email type (user rule 13 December 2026): to the site's address in the table
above (user rule 14 December 2026), cc the template's **CC** field (an address already in To is
dropped), every learner in Bcc. The
Woodlands MRT / parking / entry lines are SG only.
`mmd_class_learner_mail` records each email per learner per class start date: it goes once, a learner
registered later or a class confirmed late is caught up at the next run in a new email Bcc'd to them,
a rescheduled class gets fresh emails, and a failed email is retried at the next two runs.

**The trainer gets both emails too** (user rule 14 December 2026), in an email of their own: To the
class's trainer (`MMD_RoleManager_Helper_Trainer::resolveRunTrainer`: the assigned account, else the
`courses_trainers` email), no Cc or Bcc, greeted by name, with a line saying it is the email their
learners received. Recorded in the same ledger under the trainer's email, so it also goes once per class
start date. A class whose trainer is known only by email is first assigned to that trainer's active
dashboard account (`course_runs.trainer_user_id`, never replacing an assigned account), so the class shows
in the trainer's LMS when they sign in with the Welcome email's OTP. `--preview-to` also sends the
trainer version (`[PREVIEW trainer]`).

## Learners from Google Calendar

Sites with the calendar sync off (`mmd/gcal_sync/enabled = 0`, MY today) skip this step.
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
    php scripts/maintenance/class-learner-mail.php --send            # on the live site, as www-data

`--dry-run` changes nothing. `--preview-to` sends the selected classes' emails to one address with a
`[PREVIEW]` subject, registers nobody and records nothing. Log: `var/log/class-learner-mail.log`.

## Overlap with lms-tms

lms-tms can also mail MMS C-classes: its start-day courseware email (`runMmsCourseware`, when
`training_provider.mms_courseware_enabled` is on) and its course confirmation jobs for C-code runs it
holds. Owner decision (12 Dec 2026): ai-mms is the only sender of these emails for C-classes, so
keep those lms-tms emails off for C-classes, or learners get two.
