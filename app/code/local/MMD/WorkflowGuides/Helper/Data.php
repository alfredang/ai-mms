<?php
/**
 * Static content for the admin "Agentic Workflows" page (formerly "SOP" and
 * "Workflow Guides"; the module, route and class names keep the old name) — a step-by-step
 * reference for the features each role actually has access to, grouped in
 * two categories: Admin and Training. Content is a plain PHP array (no DB table) since guides are authored
 * by developers, not edited live by admins.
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
     * Returns the guide categories for a given role code, or an empty
     * array if the role has no guides defined.
     *
     * Shape: array of
     *   'id'    => category slug ('admin' | 'training'), the ?category= value
     *   'label' => category label
     *   'description' => one line shown on the category card
     *   'icon'  => emoji shown next to the guide title in the content header
     *   'guides' => array of
     *     'id'    => slug used for the left-nav anchor
     *     'title' => guide title
     *     'path'  => tab path shown under the title ('' if none — e.g. a
     *                conceptual explainer with no admin screen)
     *     'summary' => one line shown on the guide's card (optional)
     *     'steps' => array of ['type' => 'ACTION'|'LOGIC', 'title' => ..., 'description' => ...]
     *     'flow'  => optional: draws an animated flow chart in place of the step list
     *                (same design as the ai-lms-tms Agentic Workflows charts). Keys:
     *                'lead' => nodes before the split, 'decision' => question in the diamond
     *                ('' = no split), 'lanes' => array of ['label','title','hint','nodes'].
     *                A node is ['kind' => start|step|timer|email|store|end, 'who' => chip text,
     *                'title' => ..., 'lines' => array of strings].
     */
    public function getGuidesForRole($roleCode)
    {
        $all = $this->_getAllGuides();
        return isset($all[$roleCode]) ? $all[$roleCode] : array();
    }

    protected function _getAllGuides()
    {
        $registration = $this->_registrationGuide();
        $createClass = array(
            'id' => 'create-class',
            'title' => 'Create a Class',
            'path' => 'Dashboard → Create New Class',
            'steps' => array(
                array('type' => 'ACTION', 'title' => 'Enter the course', 'description' => 'Type the Course Reference Number (SKU / TGS code), or pick the course from the "Available Courses" dropdown.'),
                array('type' => 'ACTION', 'title' => 'Set the schedule', 'description' => 'Course Start Date / End Date and Start / End Time are required. Opening and closing registration dates and venue address details are optional.'),
                array('type' => 'ACTION', 'title' => 'Pick mode of training', 'description' => 'Required: Classroom Facilitated, Synchronous e-Learning, Asynchronous e-Learning, or Blended Learning.'),
                array('type' => 'ACTION', 'title' => 'Pick course vacancy', 'description' => 'Required: Available, Limited, or Fully Booked.'),
                array('type' => 'LOGIC', 'title' => 'Optionally assign a trainer now', 'description' => 'Check "Assign Trainer" to add a candidate at creation time, or skip and invite one later from the Trainers tab.'),
                array('type' => 'ACTION', 'title' => 'Save', 'description' => 'The class appears in All Classes with a generated Class ID (e.g. C000042).'),
            ),
        );

        $assignTrainer = array(
            'id' => 'assign-trainer',
            'title' => 'Assign a Trainer',
            'path' => 'Class Management → Trainers → Assign trainer',
            'steps' => array(
                array('type' => 'ACTION', 'title' => 'Find the class', 'description' => 'Locate the class row you want to staff.'),
                array('type' => 'ACTION', 'title' => 'Choose a trainer', 'description' => 'Select a trainer by name or email from the dropdown, then save the configuration.'),
                array('type' => 'LOGIC', 'title' => 'Check the status message', 'description' => 'An inline message confirms whether the invitation was sent successfully.'),
                array('type' => 'LOGIC', 'title' => 'Optional controls', 'description' => '"Pause Invite" and "Block Reply" can be toggled per class if you need to stop the invitation flow temporarily.'),
            ),
        );

        $takeAttendance = array(
            'id' => 'take-attendance',
            'title' => 'Take Attendance',
            'path' => 'Class Management → E-Attendance',
            'steps' => array(
                array('type' => 'ACTION', 'title' => 'Choose Active or Completed', 'description' => 'Switch tabs depending on whether the class has already ended.'),
                array('type' => 'ACTION', 'title' => 'Select the class', 'description' => 'Pick the class from the dropdown to load its roster.'),
                array('type' => 'ACTION', 'title' => 'Mark attendance', 'description' => 'Tick "Present" per learner. If left unticked, a "Reason of Absence" field appears.'),
                array('type' => 'ACTION', 'title' => 'Add a walk-in (optional)', 'description' => 'Use "Add Learner" to register someone who wasn’t already enrolled (Name + Email).'),
                array('type' => 'ACTION', 'title' => 'Save', 'description' => 'Commits the roster.'),
                array('type' => 'LOGIC', 'title' => 'Completed classes stay editable', 'description' => 'Attendance can still be corrected after the class has ended.'),
            ),
        );

        $feedback = array(
            'id' => 'feedback',
            'title' => 'Feedback',
            'path' => 'Feedback Form → Form Builder / Responses',
            'steps' => array(
                array('type' => 'ACTION', 'title' => 'Build the form', 'description' => 'In Form Builder, add questions (short text, long text, rating, multiple choice) and save — this becomes the single active template.'),
                array('type' => 'ACTION', 'title' => 'Review responses', 'description' => 'In Responses, search/filter by keyword or date range. The grid shows learner, course, class ID, trainer, submission date, and answers.'),
                array('type' => 'ACTION', 'title' => 'Edit or delete a response', 'description' => 'Both actions are available inline on each row.'),
                array('type' => 'LOGIC', 'title' => 'Learners submit from the storefront', 'description' => 'The admin only builds the form and reviews results — learners fill it out from the storefront, not the admin.'),
            ),
        );

        $certificateAdmin = array(
            'id' => 'certificate',
            'title' => 'Generate a Certificate',
            'path' => 'System Configuration → Certificates',
            'steps' => array(
                array('type' => 'LOGIC', 'title' => 'It’s mostly automatic', 'description' => 'A daily cron auto-issues certificates to learners marked Present in attendance — there’s no manual "generate" button for the normal flow.'),
                array('type' => 'ACTION', 'title' => 'Turn on auto-send', 'description' => 'Toggle "Auto-Send Enabled" under System → Configuration → Certificates. It ships off by default.'),
                array('type' => 'LOGIC', 'title' => 'Only present learners qualify', 'description' => 'A learner must be marked Present in attendance for that class before a certificate is issued.'),
            ),
        );

        $certificateTrainer = array(
            'id' => 'certificate',
            'title' => 'Send a Certificate',
            'path' => 'Per-class manual send',
            'steps' => array(
                array('type' => 'LOGIC', 'title' => 'It’s mostly automatic', 'description' => 'A daily cron auto-issues certificates to learners marked Present — manual sending is only needed if you want to push it early for a specific class.'),
                array('type' => 'ACTION', 'title' => 'Send for this class', 'description' => 'From the class, trigger "Send Certificates for This Class" to issue certificates immediately to all present learners who don’t already have one.'),
                array('type' => 'LOGIC', 'title' => 'Only present learners qualify', 'description' => 'Mark attendance before sending, otherwise eligible learners will be skipped.'),
            ),
        );

        $updateCourse = array(
            'id' => 'update-course',
            'title' => 'Update a Course',
            'path' => 'Manage Courses',
            'steps' => array(
                array('type' => 'ACTION', 'title' => 'Find the course', 'description' => 'Locate it in Manage Courses and click Edit.'),
                array('type' => 'ACTION', 'title' => 'Edit the General tab', 'description' => 'Name, SKU, price, description.'),
                array('type' => 'ACTION', 'title' => 'Edit Trainer Details', 'description' => 'Update trainer information associated with the course.'),
                array('type' => 'ACTION', 'title' => 'Edit Course Information', 'description' => 'Outcomes, prerequisites, sessions, and other course-detail fields.'),
                array('type' => 'ACTION', 'title' => 'Edit Settings', 'description' => 'Status, visibility, category.'),
                array('type' => 'ACTION', 'title' => 'Save', 'description' => 'Commits the changes.'),
                array('type' => 'LOGIC', 'title' => 'SKU prefix guardrail', 'description' => 'SKUs starting with "C" or "TGS-" are reserved for SG-synced courses and can’t be created or edited on country instances.'),
            ),
        );

        $conductLesson = array(
            'id' => 'conduct-lesson',
            'title' => 'Conduct a Lesson',
            'path' => '',
            'steps' => array(
                array('type' => 'LOGIC', 'title' => 'There’s no dedicated admin screen for this', 'description' => 'A "lesson" is the scheduled class session itself — defined by the class’s date, time, and venue. Delivery happens live (in person or online), not inside the admin.'),
                array('type' => 'ACTION', 'title' => 'Take attendance during or after the session', 'description' => 'Use E-Attendance to record who showed up.'),
                array('type' => 'ACTION', 'title' => 'Feedback is collected afterward', 'description' => 'Learners submit course/trainer feedback from the storefront once the class is done.'),
            ),
        );

        $admin    = array('id' => 'admin', 'label' => 'Admin', 'icon' => '🗂️',
            'description' => 'Registration, classes, trainers and courses.');
        $training = array('id' => 'training', 'label' => 'Training', 'icon' => '📚',
            'description' => 'Running the class: lesson delivery, attendance, feedback and certificates.');

        return array(
            'admin' => array(
                $admin + array('guides' => array($registration, $createClass, $assignTrainer, $updateCourse)),
                $training + array('guides' => array($takeAttendance, $feedback, $certificateAdmin)),
            ),
            'training_provider' => array(
                $admin + array('guides' => array($registration, $createClass, $assignTrainer, $updateCourse)),
                $training + array('guides' => array($takeAttendance, $feedback, $certificateAdmin)),
            ),
            'trainer' => array(
                $training + array('guides' => array($conductLesson, $takeAttendance, $certificateTrainer)),
            ),
            'developer' => array(
                $admin + array('guides' => array($updateCourse)),
            ),
        );
    }

    /**
     * Admin → Registration: what happens after a learner registers on the website.
     * Funded (TGS-) courses are handled by ai-lms-tms, and only the Singapore site sells
     * them; non-WSQ (C) courses are handled here. Change this chart with the code it
     * describes: Courses/Model/LmsOrderPush.php, RoleManager/Model/Cron/
     * ClassFormation.php, TrainerInvitation.php and GoogleCalendarSync.php.
     */
    protected function _registrationGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $wsq = array(
            'label' => 'Yes',
            'title' => 'WSQ course (TGS- code)',
            'hint'  => 'Handled by the TMS (ai-lms-tms)',
            'nodes' => array(
                array('kind' => 'timer', 'who' => 'TMS', 'title' => 'Start the TMS website order workflow', 'lines' => $status->lmsTriggerOn()
                    ? array(
                        'The moment the order is placed, the website sends it to the TMS with all its details: learner, course, class dates, sponsorship and company',
                        'The TMS confirms it has the order; if it does not, staff get an escalation email (Email alerts and escalation)',
                        'No schedule: each new order also brings in any order an earlier send missed, and any cancellation',
                    )
                    : array(
                        'Off on this site: funded orders are not sent to the TMS (mmd/lms_order_trigger/enabled)',
                    )),
                array('kind' => 'step', 'who' => 'TMS', 'title' => 'Find or create the class', 'lines' => array(
                    'The class is found in the TMS, imported from TPGateway, or created on TPGateway',
                    'If no class can be made (e.g. the funding period has ended), the order stops at Needs attention',
                )),
                array('kind' => 'store', 'who' => 'TMS', 'title' => 'Add the learner and show the class on the TMS Admin Calendar', 'lines' => array(
                    'Self-sponsored (or no Sponsorship choice): the learner joins the class at once',
                    'The class shows on the TMS Admin Calendar and the TMS writes its Google Calendar event; Google sends the learner no email',
                    'Employer-sponsored: the learners join after staff verify the documents',
                )),
                array('kind' => 'email', 'who' => 'TMS', 'title' => 'Send the order email with the enrolment form', 'lines' => array(
                    'Self-sponsored: the SWDA enrolment form goes to the buyer',
                    'Employer-sponsored: the company form (company, UEN, learners, supporting documents) goes to the buyer',
                    'Cc: the Cc list of the TMS email template (TMS: Training Provider → Templates → Order Enrolment Emails)',
                    'The company form is sent only when the supporting documents folder is set in the TMS',
                )),
                array('kind' => 'step', 'who' => 'TMS', 'title' => 'Enrol the learner on TPGateway', 'lines' => array(
                    'Self-sponsored: when the learner submits the form',
                    'Employer-sponsored: once staff verify the documents',
                )),
                array('kind' => 'email', 'who' => 'TMS', 'title' => 'Email the submitted form to staff', 'lines' => array(
                    'The form data and supporting documents go to the To and Cc lists of the TMS email template',
                )),
                array('kind' => 'end', 'who' => 'Staff', 'title' => 'Orders that stop: Needs attention', 'lines' => array(
                    'Staff get the Needs attention alert email, once a day for each order, and click Retry in the TMS',
                    'A cancelled website order is stopped by the TMS on its next read',
                )),
            ),
        );
        $nonWsq = array(
            'label' => 'No',
            'title' => 'Non-WSQ course (C code)',
            'hint'  => 'Handled by this system',
            'nodes' => array(
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Create the class', 'lines' => array(
                    'Every minute, new orders are read: same course and same start date join one class',
                    'A new class gets its Class ID (e.g. C000042) and shows on the Admin Calendar',
                )),
                array('kind' => 'step', 'who' => 'This system', 'title' => 'Add the learner to the class', 'lines' => array(
                    'The learner\'s name and email go on the class roster; the same learner is never added twice',
                )),
                array('kind' => 'email', 'who' => 'Trainer', 'title' => 'Invite a trainer to take the class', 'lines' => array(
                    $status->autoInviteOn()
                        ? 'Monday and Thursday at 10:00: each class with learners and no trainer has the next trainer of the course invited by email'
                        : 'Automated Invitations is OFF: staff click Send Invitation for the class (Class Management → All Classes), or switch it on there',
                    'The trainer accepts or declines from the email',
                )),
                array('kind' => 'step', 'who' => 'Google', 'title' => 'Create the Google Calendar event', 'lines' => array(
                    'One event per class, written at once when the class or its roster changes',
                    'Every registered learner is added as a guest; Google sends them no email',
                )),
                array('kind' => 'store', 'who' => 'Google', 'title' => 'Add a Google Meet link', 'lines' => array(
                    'A Meet link is made for the event when the class has none',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Save the Meet link on the class', 'lines' => array(
                    'The class page and the class emails show the link',
                )),
            ),
        );

        // Funded (TGS-) courses are sold on the Singapore site only.
        $isSg  = $status->isSg();
        $lanes = $isSg ? array($wsq, $nonWsq) : array($nonWsq);

        return array(
            'id' => 'registration',
            'title' => 'Registration',
            'path' => 'Website order → class, calendar, emails',
            'summary' => $isSg
                ? 'What happens after a learner registers on the website, for WSQ and non-WSQ courses.'
                : 'What happens after a learner registers on the website.',
            'steps' => array(),
            'flow' => array(
                'lead' => array(
                    array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner registers on the website', 'lines' => array(
                        'The learner picks the course date and time and completes checkout',
                        'The order is the registration; the learner gets the website\'s order confirmation email',
                    )),
                ),
                'decision' => $isSg ? 'WSQ course (TGS- code)?' : '',
                'lanes' => $lanes,
            ),
        );
    }
}
