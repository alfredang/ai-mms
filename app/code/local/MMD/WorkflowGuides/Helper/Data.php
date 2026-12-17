<?php
/**
 * Static content for the admin "Agentic Workflows" page (formerly "SOP" and "Workflow Guides";
 * the module, route and class names keep the old name): how each process works, drawn as an
 * animated flow chart in the ai-lms-tms Direct Application style, grouped in two categories,
 * Admin and Training. Content is a plain PHP array (no DB table): workflows are authored by
 * developers, and each chart is changed together with the code it describes.
 */
class MMD_WorkflowGuides_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** Roles that get an Agentic Workflows tab at all. */
    public function allowedRoles()
    {
        return array('admin', 'training_provider', 'trainer', 'developer');
    }

    public function isAllowed()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed($this->allowedRoles());
    }

    /**
     * Returns the workflow categories for a given role code, or an empty array if the role has none.
     *
     * Shape: array of
     *   'id'    => category slug ('admin' | 'training'), the ?category= value
     *   'label' => category label
     *   'description' => one line shown on the category card
     *   'icon'  => emoji, mapped to an SVG by the template
     *   'guides' => array of
     *     'id'      => slug, the ?guide= value
     *     'title'   => short name (sidebar, cards); the page says "<title> Agentic Workflow"
     *     'summary' => one line shown on the workflow's card
     *     'flow'    => 'summary' (the arrow line under the title), 'updated' (date the chart was
     *                  last matched to the code), 'heading' (left column head), 'alerts_note'
     *                  (Email Alerts tab), 'recipients_form' (email lists editable there, keys of
     *                  MMD_WorkflowGuides_Helper_Status::recipientFields()) and 'nodes': one column,
     *                  each node ['kind' => start|timer|process|decision|end, 'who' => chip,
     *                  'title', 'lines']. A decision may carry 'escalate' (its "No" branch: an
     *                  escalation point, see _emailEsc / _screenEsc), 'auto' (what runs by itself
     *                  first: 'title', 'lines', 'then'), or 'side' (a normal branch: 'label',
     *                  'title', 'lines', optional 'escalate'); 'next' is the label of the line
     *                  down to the next node (default "Yes", or "No" when there is a side).
     */
    public function getGuidesForRole($roleCode)
    {
        $all = $this->_getAllGuides();
        return isset($all[$roleCode]) ? $all[$roleCode] : array();
    }

    protected function _getAllGuides()
    {
        $registration  = $this->_registrationGuide();
        $createClass   = $this->_createClassGuide();
        $assignTrainer = $this->_assignTrainerGuide();
        $updateCourse  = $this->_updateCourseGuide();
        $attendance    = $this->_attendanceGuide();
        $feedback      = $this->_feedbackGuide();
        $certificate   = $this->_certificateGuide();
        $lesson        = $this->_lessonGuide();

        $admin    = array('id' => 'admin', 'label' => 'Admin', 'icon' => '🗂️',
            'description' => 'Registration, classes, trainers and courses.');
        $training = array('id' => 'training', 'label' => 'Training', 'icon' => '📚',
            'description' => 'Running the class: lesson delivery, attendance, feedback and certificates.');

        return array(
            'admin' => array(
                $admin + array('guides' => array($registration, $createClass, $assignTrainer, $updateCourse)),
                $training + array('guides' => array($attendance, $feedback, $certificate)),
            ),
            'training_provider' => array(
                $admin + array('guides' => array($registration, $createClass, $assignTrainer, $updateCourse)),
                $training + array('guides' => array($attendance, $feedback, $certificate)),
            ),
            'trainer' => array(
                $training + array('guides' => array($lesson, $attendance, $certificate)),
            ),
            'developer' => array(
                $admin + array('guides' => array($updateCourse)),
            ),
        );
    }

    /** A workflow's page data with the shared defaults. */
    protected function _guide($id, $title, $summary, $heading, $flowSummary, $alertsNote, array $nodes)
    {
        return array(
            'id' => $id,
            'title' => $title,
            'summary' => $summary,
            'flow' => array(
                'updated' => '17 Dec 2026',
                'heading' => $heading,
                'summary' => $flowSummary,
                'alerts_note' => $alertsNote,
                'recipients_form' => array(),
                'nodes' => $nodes,
            ),
        );
    }

    /**
     * Admin → Create a Class (Class Management → Create New Class). Code:
     * dashboard/index.phtml (panel create_class) and CoursesaveController::createNewClassAction.
     */
    protected function _createClassGuide()
    {
        $screen = 'Shown on screen when Save is clicked; nothing is saved';
        return $this->_guide('create-class', 'Create a Class',
            'Make a non-WSQ class by hand, before any learner registers.',
            'Staff steps',
            'Course code and schedule → form checked → non-WSQ (C code) course only → class saved with its Class ID → optional trainer added to the course\'s trainer list → Google event written when the first learner joins.',
            'Every escalation of this workflow is a message on the screen of the person creating the class. No email is sent.',
            array(
                array('kind' => 'start', 'who' => 'Staff', 'title' => 'Open Create New Class', 'lines' => array(
                    'Class Management → Classes → Create New Class',
                    'Type the course code (SKU) or pick the course from Available Courses',
                )),
                array('kind' => 'process', 'who' => 'Staff', 'title' => 'Enter the schedule', 'lines' => array(
                    'Required: start and end date, start and end time',
                    'Optional: registration dates, venue, mode of training, vacancy, a trainer',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Form complete?', 'escalate' => $this->_screenEsc(
                    'A required field is missing, or a date or time is out of order',
                    'Fill in the course code and both dates and times. The end date cannot be before the start date; on a one-day class the end time must be after the start time. A ticked trainer must be picked.',
                    $screen)),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Non-WSQ course (C code)?', 'escalate' => $this->_screenEsc(
                    'Classes can only be created for C-code courses',
                    'WSQ, CASL and IBF (TGS-) classes are made in the TMS, not here.',
                    $screen)),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Course found?', 'escalate' => $this->_screenEsc(
                    'No course has this code',
                    'Check the code in Manage Courses and try again.',
                    $screen)),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'New date and times?', 'escalate' => $this->_screenEsc(
                    'A class of this course with the same date and times already exists',
                    'Open that class in All Classes instead. The same date with different times makes a separate class.',
                    'Shown on screen as "Could not create class" (duplicate entry); nothing is saved')),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Save the class', 'lines' => array(
                    'The class gets the next Class ID (e.g. C000042) and shows in All Classes and on the Admin Calendar',
                    'The course\'s "new from / to" dates are set to the class dates',
                )),
                array('kind' => 'process', 'who' => 'Staff', 'title' => 'Trainer (optional)', 'lines' => array(
                    'A ticked trainer is added to the course\'s trainer list only; no invitation is sent',
                    'An inactive account, or one without the trainer role, is left out without a message',
                    'Invite the trainer from the Assign a Trainer workflow',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Class ready for registrations', 'lines' => array(
                    'No email is sent and no Google event is made yet',
                    'The Google event and Meet link are written when the first learner joins or the class is edited',
                )),
            )
        );
    }

    /**
     * Admin → Assign a Trainer. Code: RoleManager/Model/TrainerInvitationService.php,
     * Model/Cron/TrainerInvitation.php (job mmd_rolemanager_trainer_invitation, Mon + Thu 10:00),
     * CoursesaveController::sendTrainerInvitationAction / updateInvitationFlagsAction.
     */
    protected function _assignTrainerGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $days   = max(1, min(365, (int) (Mage::getStoreConfig('mmd/trainer_invitation/window_days') ?: 30)));
        $cc     = $status->addresses(MMD_WorkflowGuides_Helper_Status::INVITE_CC_PATH);
        $guide  = $this->_guide('assign-trainer', 'Assign a Trainer',
            'How a non-WSQ class gets its trainer: invitation by email, accept or decline, next trainer.',
            'Automatic flow',
            'Class with learners and no trainer → invitation job Monday and Thursday 10:00, or Send Invitation → next trainer of the course invited by email → accept: trainer on the class and its Google event; decline: next trainer invited at once.',
            'Most escalations here are messages on screen. No email is sent when nobody is left to invite or a trainer does not reply: watch for classes still without a trainer in Class Management → All Classes.',
            array(
                array('kind' => 'start', 'who' => 'This system', 'title' => 'A class needs a trainer', 'lines' => array(
                    'A non-WSQ (C code) class with learners and no trainer',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Send the invitation', 'lines' => array(
                    $status->autoInviteOn()
                        ? 'Automated Invitations is ON: Monday and Thursday at 10:00, for classes starting in the next ' . $days . ' days'
                        : 'Automated Invitations is OFF: the Monday and Thursday job sends nothing (switch: Class Management → All Classes)',
                    'Or staff click Send Invitation for the class (All Classes)',
                    'The job skips TGS- classes, paused classes and classes with an invitation already out',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Invitation can go?', 'escalate' => $this->_screenEsc(
                    'Invitations are paused, a trainer has accepted, or the TMS runs this class',
                    'Switch Pause Invite off (All Classes) to invite again. A class with an accepted trainer, or a TMS class, needs no invitation from here.',
                    'Shown on screen when Send Invitation is clicked; the scheduled job skips the class')),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Pick the next trainer', 'lines' => array(
                    'The course\'s trainer list, in its order, starting after the last trainer invited',
                    'Trainers already invited, declined or blocked, and trainers with no email, are skipped',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'A trainer left to invite?', 'escalate' => $this->_screenEsc(
                    'Every trainer of the course has been invited',
                    'Add trainers to the course (Edit Course → Trainers) and click Send Invitation, or assign a trainer by hand.',
                    'Shown on screen after Send Invitation. After a decline nobody is told (no email)')),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => '✉ Invitation email to the trainer', 'lines' => array(
                    'To the trainer, Cc: ' . ($cc ? implode(', ', $cc) : 'nobody yet (Registration → Email Alerts)'),
                    'The trainer accepts or declines from the email; the "confirm by" date (2 days) is a request only',
                    'Wording: Email Templates → Trainer Invitation',
                )),
                array('kind' => 'decision', 'who' => 'Trainer', 'title' => 'Trainer replied?', 'escalate' => $this->_screenEsc(
                    'No reply from the trainer',
                    'Nothing expires and no reminder is sent; the scheduled job skips a class with a pending invitation. Click Send Invitation to invite the next trainer.',
                    'No email: the class shows the invitation as pending in All Classes')),
                array('kind' => 'decision', 'who' => 'Trainer', 'title' => 'Accepted?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Declined: the next trainer is invited at once',
                    'lines' => array(
                        'The trainer gets a thank-you email (same Cc)',
                        'The next trainer of the course is invited straight away; when nobody is left, nothing more is sent',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Class still open to replies?', 'escalate' => $this->_screenEsc(
                    'Replies are blocked, or another trainer has already taken the class',
                    'The trainer is told "Another trainer has already been assigned". Switch Block Reply off (All Classes) if this trainer should take it.',
                    'Shown to the trainer on the reply page; staff are not emailed')),
                array('kind' => 'process', 'who' => 'Google', 'title' => 'Trainer on the class', 'lines' => array(
                    'The trainer is saved on the class and its Google Calendar event is updated at once',
                    'The trainer gets a thank-you email (same Cc)',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Done', 'lines' => array(
                    'The class shows its trainer in All Classes, on the Admin Calendar and on the trainer\'s calendar',
                )),
            )
        );
        $guide['flow']['recipients_form'] = array('invite_cc');
        return $guide;
    }

    /** Admin → Update a Course. Code: CoursesaveController::saveAction (Edit Course form). */
    protected function _updateCourseGuide()
    {
        $partner = strtolower((string) getenv('MMS_MODE')) === 'country';
        $nodes = array(
            array('kind' => 'start', 'who' => 'Staff', 'title' => 'Open the course', 'lines' => array(
                'Manage Courses → Edit',
            )),
            array('kind' => 'process', 'who' => 'Staff', 'title' => 'Change the course', 'lines' => array(
                'General: name, code, price, description',
                'Lesson Details, Trainers, Course Information, Schedule, Settings (status, visibility, category) and SEO',
            )),
            array('kind' => 'decision', 'who' => 'This system', 'title' => 'Course found?', 'escalate' => $this->_screenEsc(
                'The course was not found',
                'Open it again from Manage Courses; it may have been deleted.',
                'Shown on screen; nothing is saved')),
        );
        if ($partner) {
            $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Course code allowed?', 'escalate' => $this->_screenEsc(
                'C and TGS- codes are kept for courses copied from Singapore',
                'Keep the course code as it is; a code change for these courses is made in Singapore.',
                'Shown on screen; nothing is saved'));
        }
        $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Save the course', 'lines' => array(
            'The course is saved for the whole site',
            'A changed schedule refreshes the prices and clears the cache',
            'No email is sent and nothing is copied to another site on save',
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Saved?', 'escalate' => $this->_screenEsc(
            'Could not save course changes',
            'Read the reason shown, fix that field and save again.',
            'Shown on screen in the course editor'));
        $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Course page updated', 'lines' => array(
            'Every enabled course stays visible and open for registration',
            'To take a course off the storefront, disable it (Settings → Status)',
        ));
        return $this->_guide('update-course', 'Update a Course',
            'Edit a course\'s details, schedule and settings.',
            'Staff steps',
            'Open the course → change it → course found' . ($partner ? ' and code allowed' : '') . ' → saved for the whole site → course page updated.',
            'Every escalation of this workflow is a message on the screen of the person saving. No email is sent.',
            $nodes);
    }

    /**
     * Training → Take Attendance. Code: Attendance/controllers/IndexController.php (/checkin),
     * Attendance/Helper/Data.php (publicCheckIn, autoSessionKey), Adminhtml/AttendanceController.php.
     */
    protected function _attendanceGuide()
    {
        $learner = 'Shown to the learner on the check-in page';
        return $this->_guide('take-attendance', 'Take Attendance',
            'QR check-in by the learner, and E-Attendance by the trainer or staff.',
            'Automatic flow',
            'Learner scans the class QR → link and time checked → name, email and signature → walk-in registered at once → marked present for the session the clock picks → trainer checks E-Attendance → attendance counts towards the certificate.',
            'Every escalation of this workflow is a message on screen. No email is sent.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner scans the class QR', 'lines' => array(
                    'Class page → Take Attendance: one QR for the whole class',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Valid link?', 'escalate' => $this->_screenEsc(
                    'This check-in link is not valid',
                    'Show the QR again from the class page: each link is signed for its class.',
                    $learner)),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Check-in open?', 'escalate' => $this->_screenEsc(
                    'Check-in is not open for this class right now',
                    'Check-in runs from the class start date to one day after it ends: AM 08:00 to 12:00, PM 12:00 to 18:00 on a class day. Outside that, mark the learner in E-Attendance.',
                    $learner)),
                array('kind' => 'process', 'who' => 'Learner', 'title' => 'Enter the details', 'lines' => array(
                    'Name, email and signature; phone number optional (a known phone fills in the rest)',
                    'Malaysia: HRD Corp details (employer, NRIC, citizenship) are asked, optional',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'On the class roster?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Walk-in: registered at once',
                    'lines' => array(
                        'A learner account is made and the learner joins the class roster (marked walk-in)',
                        'The class\'s Google Calendar event is updated',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Marked present', 'lines' => array(
                    'For the session the clock picks (AM or PM)',
                    'Day 1: the class WhatsApp group is shown; a linked practice exam is registered at once',
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'E-Attendance', 'lines' => array(
                    'Class Management → E-Attendance: tick Present, give a reason of absence, add a learner',
                    'Trainer, Training Provider, Admin and Developer can use it',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Reason given for a finished class?', 'escalate' => $this->_screenEsc(
                    'A change to a finished class needs a reason',
                    'Enter a reason of at least 5 characters; every change is logged.',
                    'Shown on screen in E-Attendance; nothing is saved')),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Attendance saved', 'lines' => array(
                    'It counts towards the certificate (see the Certificates workflow)',
                    'Malaysia: saving reopens the trainer\'s final confirmation; the HRDF signed sheet is downloaded per day',
                )),
            )
        );
    }

    /** Training → Feedback. Code: FeedbackForm (RespondController, Helper::saveSubmission, Model/Cron/Digest.php). */
    protected function _feedbackGuide()
    {
        $cc = array('SG' => 'angch@ and tansc@', 'MY' => 'angch@ and saeid@', 'GH' => 'angch@ and siraj@');
        $site = Mage::helper('mmd_mobileapi')->countryCode();
        return $this->_guide('feedback', 'Feedback',
            'Learner reviews of the class, published after the class, and the Class Evaluation email to the trainer.',
            'Automatic flow',
            'Learner opens the class feedback link → review saved as pending → daily 18:30: reviews published once the class has ended → Class Evaluation email to the trainer.',
            'The one escalation is a message to the learner. The 18:30 job sends no alert when it fails: its result is in Cron Jobs and var/log/feedback_digest.log.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner opens the feedback form', 'lines' => array(
                    'From the class\'s feedback link or QR',
                    'Staff set the questions in Feedback Form → Form Builder',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Valid link?', 'escalate' => $this->_screenEsc(
                    'This feedback link is no longer valid',
                    'Share the class\'s feedback link or QR again from the class page.',
                    'Shown to the learner')),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Save the review as pending', 'lines' => array(
                    'The answers are saved (Feedback Form → Responses) and the review waits, unpublished',
                    'A rating left empty counts as 5 stars',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 18:30', 'lines' => array(
                    'Pending reviews of classes whose last day has come are published on the course page; ratings are refreshed',
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => '✉ Class Evaluation email', 'lines' => array(
                    'For each class that ended in the last 7 days, once per class',
                    'To the trainer, Cc ' . (isset($cc[$site]) ? $cc[$site] : 'the site\'s fixed list') . ' (fixed in the code)',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Trainer email on file?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Sent to the staff list instead',
                    'lines' => array('The Class Evaluation email goes To the staff list'),
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Done', 'lines' => array(
                    'Reviews show on the course page; answers stay in Responses',
                )),
            )
        );
    }

    /**
     * Training → Certificates. Code: Certificate/Model/Cron/AutoSend.php (job mmd_certificate_auto_send,
     * daily 18:30), Certificate/Helper/Data.php, Adminhtml/CertificateController.php,
     * RoleManager/Model/FranchiseControlService.php.
     */
    protected function _certificateGuide()
    {
        $pct  = (int) (Mage::getStoreConfig('mmd/certificate/attendance_threshold_pct') ?: 60);
        $auto = Mage::getStoreConfigFlag('mmd/certificate/auto_enabled');
        $site = Mage::helper('mmd_mobileapi')->countryCode();
        return $this->_guide('certificate', 'Certificates',
            'Certificates of attendance for non-WSQ classes: sent at 18:30 after the class, or by hand.',
            'Automatic flow',
            'Class ends → daily 18:30: classes ended in the last 7 days → auto-send on? → attendance at or above ' . $pct . '% → certificate made and emailed → error shown on the Class Certificate page.',
            'No email is sent to staff when a certificate fails: the learner shows Error on the Class Certificate page and the reason is in var/log/certificates.log.',
            array(
                array('kind' => 'start', 'who' => 'This system', 'title' => 'The class ends', 'lines' => array(
                    'Attendance is marked (Take Attendance workflow)',
                    'Non-WSQ (C code) classes only: WSQ, CASL and IBF certificates come from the TMS',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 18:30', 'lines' => array(
                    'Classes that ended in the last 7 days, with someone present and not yet issued',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Auto-send on?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Staff send them by hand',
                    'lines' => array(
                        'Auto-send is ' . ($auto ? 'ON' : 'OFF') . ' on this site (mmd/certificate/auto_enabled)',
                        'Class page → Certificate: Send to All or Send Selected (no attendance check' . ($site === 'MY' ? ', except in Malaysia' : '') . ')',
                        'Partner sites paying per learner: certificates are released when the class fee is marked paid',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Attendance ' . $pct . '% or more?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'No certificate for this learner',
                    'lines' => array(
                        'A learner below ' . $pct . '% gets none automatically; staff can still send one by hand',
                        $site === 'MY'
                            ? 'Malaysia: counted in training minutes, after the timetable and the trainer\'s final confirmation'
                            : 'The threshold is set in Class Certificate settings (default 60%)',
                    ),
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ Certificate made and emailed', 'lines' => array(
                    'PDF certificate signed by Dr. Alfred Ang, emailed to the learner',
                    'Reply-To the site\'s sales address' . ($site === 'SG' ? '' : '; Bcc the site manager'),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Sent?', 'escalate' => $this->_screenEsc(
                    'The certificate could not be made or sent',
                    'Open the class\'s Certificate page, find the learner marked Error and click Send Selected again.',
                    'No email: Error on the Class Certificate page; the reason is in certificates.log')),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Done', 'lines' => array(
                    'The certificate is on the learner\'s account and in the mobile app',
                )),
            )
        );
    }

    /**
     * Training → Conduct a Lesson (trainer). Code: lessonquiz/lesson-view.phtml, LessonQuiz,
     * PracticeExam, RoleManager/Model/ClassLearnerMail.php.
     */
    protected function _lessonGuide()
    {
        return $this->_guide('conduct-lesson', 'Conduct a Lesson',
            'What the trainer does on the class days, and what the system does around them.',
            'Trainer steps',
            'Learner emails 7 and 3 days before → class page: attendance QR and WhatsApp group → teach from the Lesson, quiz by QR → results and leaderboard → practice exam when the course has one → feedback and certificates at 18:30.',
            'Every escalation of this workflow is a message on screen. No email is sent.',
            array(
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Before the class', 'lines' => array(
                    '10:00, 7 days before: Final Class Confirmation email to the learners',
                    '10:00, 3 days before: Welcome to LMS email',
                )),
                array('kind' => 'start', 'who' => 'Trainer', 'title' => 'Open the class page', 'lines' => array(
                    'Show the Take Attendance QR and the class WhatsApp group QR (Take Attendance workflow)',
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Teach from the Lesson', 'lines' => array(
                    'Topics, sub topics, links and videos of the course',
                    'Show QR on a quiz: learners take it on their phones, with a live count',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Quiz link valid?', 'escalate' => $this->_screenEsc(
                    'This quiz link is not valid, or the quiz is not available',
                    'Show the QR again from the Lesson: each link is signed for its class.',
                    'Shown to the learner on the quiz page')),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Results and leaderboard', 'lines' => array(
                    'Quiz Results: every learner and every quiz, best score per cell',
                    'Leaderboard: full screen, refreshes every 15 seconds',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Course has a practice exam?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Skip this step',
                    'lines' => array('No practice exam is linked to the course, or this site has no exams access'),
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Practice exam', 'lines' => array(
                    'Register all, or show the Self-Register QR (open from 1 day before the class to 7 days after)',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'After the class', 'lines' => array(
                    '18:30: reviews published, Class Evaluation email to the trainer, certificates sent',
                )),
            )
        );
    }

    /**
     * Admin → Registration: what happens after a learner registers on the website.
     * Funded (TGS-) courses are handled by ai-lms-tms, and only the Singapore site sells
     * them; non-WSQ (C) courses are handled here. Change this chart with the code it
     * describes: Courses/Model/LmsOrderPush.php, RoleManager/Model/Cron/ClassFormation.php,
     * CourseRunEnrolmentService.php, WorkflowGuides/Model/FlowAlert.php and GoogleCalendarSync.php.
     */
    protected function _registrationGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $isSg   = $status->isSg();
        $nodes  = array(
            array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner registers on the website', 'lines' => array(
                'The learner picks the course date and time and completes checkout',
                'The order is the registration; the learner gets the website\'s order confirmation email (copy list: Email Alerts tab)',
            )),
        );
        if ($isSg) {
            $wsq = array(
                'label' => 'Yes',
                'title' => 'Handled by the TMS (ai-lms-tms)',
                'lines' => $status->lmsTriggerOn()
                    ? array(
                        'The moment the order is placed (or cancelled), the website sends it to the TMS with all its details: learner, course, class dates, sponsorship and company',
                        'The TMS finds or creates the class, adds the learner, writes its Google event and emails the enrolment form',
                        'The TMS answers with the items it saved; a missing item is looked up again 45 seconds later',
                    )
                    : array(
                        'Off on this site: funded orders are not sent to the TMS (mmd/lms_order_trigger/enabled)',
                    ),
            );
            if ($status->lmsTriggerOn()) {
                $wsq['escalate'] = $this->_emailEsc(
                    'The order did not reach the TMS',
                    'Open the order in the TMS (Order Enrolment); if it is not there, resend it: php scripts/maintenance/lms-order-push.php <order number>.',
                    $status->addresses(MMD_WorkflowGuides_Helper_Status::LMS_ALERT_TO_PATH),
                    $status->addresses(MMD_WorkflowGuides_Helper_Status::LMS_ALERT_CC_PATH)
                );
            }
            $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'WSQ course (TGS- code)?', 'side' => $wsq);
        }
        $nodes[] = array('kind' => 'timer', 'who' => 'This system', 'title' => 'Create the class', 'lines' => array(
            'Every minute, new orders are read (job Class Formation)',
            'Only non-WSQ courses (C code) form classes here; TGS- and other codes are skipped',
            'Same course and same start date join one class; a new class gets its Class ID (e.g. C000042) and shows on the Admin Calendar',
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Job running?', 'escalate' => $this->_emailEsc(
            'The Registration workflow stopped',
            'The class job failed, or has not finished a run in 15 minutes: check that the scheduler (cron) runs on this server, then read the job\'s message in Cron Jobs.',
            $status->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_TO_PATH),
            $status->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_CC_PATH)
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Add the learner to the class', 'lines' => array(
            'The learner\'s name and email go on the class roster; the same learner is never added twice',
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'Google', 'title' => 'Google Calendar event and Meet link', 'lines' => array(
            'One event per class, written at once when the class or its roster changes',
            'A Meet link is made when the class has none and saved on the class; the class page and class emails show it',
            'Every registered learner is added as a guest; Google sends them no email',
            'One way only: nothing changed on Google Calendar is copied back',
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Invite a trainer', 'lines' => array(
            $status->autoInviteOn()
                ? 'Monday and Thursday at 10:00: each class with learners and no trainer has the next trainer of the course invited by email'
                : 'Automated Invitations is OFF: staff click Send Invitation for the class (Class Management → All Classes), or switch it on there',
            'See the Assign a Trainer workflow',
        ));
        $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Done', 'lines' => array(
            'The class shows on the Admin Calendar with its roster, Meet link and trainer',
        ));

        return array(
            'id' => 'registration',
            'title' => 'Registration',
            'summary' => $isSg
                ? 'What happens after a learner registers on the website, for WSQ and non-WSQ courses.'
                : 'What happens after a learner registers on the website.',
            'flow' => array(
                'updated' => '17 Dec 2026',
                'heading' => 'Automatic flow',
                'summary' => ($isSg ? 'Website order → WSQ (TGS-) orders sent to the TMS at once, with an escalation email when the TMS does not confirm → ' : 'Website order → ')
                    . 'non-WSQ class formed every minute → learner on the class roster → Google event and Meet link → trainer invited, with an hourly check that the flow is running.',
                'alerts_note' => 'Each escalation is an email to the lists below. The "workflow stopped" alert is checked every hour and sent once a day for the same cause, from the live site only.',
                'recipients_form' => $isSg
                    ? array('order_copy', 'alert_to', 'alert_cc', 'lms_alert_to', 'lms_alert_cc', 'invite_cc')
                    : array('order_copy', 'alert_to', 'alert_cc', 'invite_cc'),
                'nodes' => $nodes,
            ),
        );
    }

    /** An escalation point that emails staff. $to / $cc: the live address lists. */
    protected function _emailEsc($title, $action, $to, $cc)
    {
        return array('channel' => 'email', 'title' => $title, 'action' => $action, 'to' => $to, 'cc' => $cc);
    }

    /** An escalation point that is a message on the screen (the person acting is told at once). */
    protected function _screenEsc($title, $action, $told)
    {
        return array('channel' => 'screen', 'title' => $title, 'action' => $action, 'told' => $told);
    }
}
