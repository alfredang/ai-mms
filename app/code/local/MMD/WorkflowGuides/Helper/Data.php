<?php
/**
 * Static content for the admin "Agentic Workflows" page (formerly "SOP" and "Workflow Guides";
 * the module, route and class names keep the old name): how each process works, drawn as an
 * animated flow chart in the ai-lms-tms Direct Application style, grouped in two categories,
 * Registration (id 'admin') and Training. Content is a plain PHP array (no DB table): workflows are authored by
 * developers, and each chart is changed together with the code it describes.
 */
class MMD_WorkflowGuides_Helper_Data extends Mage_Core_Helper_Abstract
{
    /** Roles that get an Agentic Workflows tab at all. */
    public function allowedRoles()
    {
        return array('admin', 'training_provider', 'trainer');
    }

    public function isAllowed()
    {
        return Mage::helper('mmd_rolemanager')->isRoleAllowed($this->allowedRoles());
    }

    /**
     * Returns the workflow categories for a given role code, or an empty array if the role has none.
     *
     * Shape: array of
     *   'id'    => category slug ('admin' | 'training' | 'wsq' | 'finance' | 'marketing' | 'security'), the ?category= value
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
     *                  each node ['kind' => start|timer|process|subflow|decision|end, 'who' => chip,
     *                  'title', 'lines', optional 'opens' => the id of the workflow it links to, or a list id => link text]. A decision may carry 'escalate' (its "No" branch: an
     *                  escalation point, see _emailEsc / _screenEsc), 'auto' (what runs by itself
     *                  first: 'title', 'lines', 'then'), or 'side' (a normal branch: 'label',
     *                  'title', 'lines', optional 'escalate' and 'opens'); 'next' is the label of the line
     *                  down to the next node (default "Yes", or "No" when there is a side).
     */
    public function getGuidesForRole($roleCode)
    {
        $all = $this->_getAllGuides();
        return isset($all[$roleCode]) ? $all[$roleCode] : array();
    }

    protected function _getAllGuides()
    {
        // User request 2026-12-17: Admin holds one flow, the Website Course Registration; Training
        // holds the non-WSQ flows, as on ai-lms-tms (Trainer Assignment, its two subflows, Delivery,
        // Certificate). Old ?guide= links resolve through resolveGuideId().
        // User request 2026-12-18: no All Workflows, Create a Class or Update a Course workflow;
        // Training in the ai-lms-tms Class Delivery order: Trainer Assignment, its two subflows,
        // Pre Class Info, Delivery (attendance included), Certificate. Registration split into a WSQ
        // and a Non-WSQ Registration Subflow; MY and GH follow the non-WSQ one only. Class Evaluation
        // Subflow (the 18:30 email and the course-page reviews) after Delivery, 2026-12-18.
        $registration = $this->_registrationGuide();
        $nonWsq       = $this->_nonWsqRegistrationGuide();
        // The WSQ Registration Subflow is Singapore's only: MY and GH sell non-WSQ courses only.
        $adminGuides  = Mage::helper('mmd_workflowguides/status')->isSg()
            ? array($registration, $this->_wsqRegistrationGuide(), $nonWsq)
            : array($registration, $nonWsq);
        $preClass     = $this->_preClassGuide();
        $delivery     = $this->_deliveryGuide();
        $evaluation   = $this->_classEvaluationGuide();
        // LMS Course Reviews (user request 2026-12-30): Singapore only, where the LMS holds the WSQ classes; staff only.
        $lmsReviews   = Mage::helper('mmd_workflowguides/status')->isSg() ? array($this->_lmsCourseReviewsGuide()) : array();
        $assignment   = $this->_trainerAssignmentGuide();
        $subflow      = $this->_assignmentSubflowGuide();
        $ranking      = $this->_rankingSubflowGuide();
        $certificate  = $this->_certificateGuide();
        $reschedule   = $this->_rescheduleGuide();   // staff only (user request 2026-12-20)
        $withdrawal   = $this->_withdrawalGuide();   // staff only (user request 2026-12-21)
        // Certificate Request (user request 2026-12-29): the form is on the Singapore website only. Staff only.
        $request      = Mage::helper('mmd_workflowguides/status')->isSg() ? array($this->_certificateRequestGuide()) : array();

        // The category keeps its id 'admin' (shared ?category= links); its label is Registration
        // (user request 2026-12-20).
        $admin    = array('id' => 'admin', 'label' => 'Registration', 'icon' => '🗂️',
            'description' => 'What happens after a learner registers on the website.');
        $training = array('id' => 'training', 'label' => 'Training', 'icon' => '📚',
            'description' => 'Classes: trainer assignment and ranking, class reschedule and withdrawal, pre-class emails, delivery and attendance, class evaluation, course reviews, certificates.');

        $staff = array(
            $admin + array('guides' => $adminGuides),
            $training + array('guides' => array_merge(array($assignment, $subflow, $ranking, $reschedule, $withdrawal, $preClass, $delivery, $evaluation), $lmsReviews, array($certificate), $request)),
        );
        // WSQ Processes (user request 2026-12-21): the SWDA Personal and Company Form Submission flows.
        // Singapore only (SWDA is Singapore's), staff only.
        if (Mage::helper('mmd_workflowguides/status')->isSg()) {
            $staff[] = array('id' => 'wsq', 'label' => 'WSQ Processes', 'icon' => '📝',
                'description' => 'The SWDA Personal Form and SWDA Company Form: sent to the LMS, which enrols the learners, assigns the trainer and sends the invoice for the net fee.',
                'guides' => array($this->_swdaPersonalGuide(), $this->_swdaCompanyGuide()));
            // Finance (user request 2026-12-21): the Invoice Request flow. Singapore only: the WSQ side is
            // the LMS's and the non-WSQ side is QuickBooks, which MY and GH do not use.
            $staff[] = array('id' => 'finance', 'label' => 'Finance', 'icon' => '💰',
                'description' => 'An invoice request: personal or company, WSQ or non-WSQ. WSQ is handed to the LMS; a non-WSQ invoice is made here.',
                'guides' => array($this->_invoiceRequestGuide()));
        }

        // Marketing (user request 2026-12-21), every site: each site feeds its own Hostinger Reach list.
        // Newsletter, Blog and Lead Capture added 2026-12-22, Testimonials 2026-12-29 (user requests).
        $staff[] = array('id' => 'marketing', 'label' => 'Marketing', 'icon' => '📣',
            'description' => 'The newsletter, the blog, the testimonials and every enquiry: AI drafts each piece, a reviewer approves it, 5-star learner reviews become testimonials, and every registration and enquiry joins this site\'s newsletter list.',
            'guides' => array($this->_newsletterGuide(), $this->_blogGuide(), $this->_testimonialsGuide(), $this->_leadCaptureGuide(), $this->_reachSubscriberGuide()));

        // Security (user request 2026-12-26), every site, as on ai-lms-tms.
        $staff[] = array('id' => 'security', 'label' => 'Security', 'icon' => '🛡️',
            'description' => 'Personal data is not kept longer than needed: the NRIC, phone number and date of birth of old orders are masked every week.',
            'guides' => array($this->_dataSanitisationGuide()));

        return array(
            'admin' => $staff,
            'training_provider' => $staff,
            'trainer' => array(
                $training + array('guides' => array($preClass, $delivery, $evaluation, $certificate)),
            ),
        );
    }

    /** Old workflow ids (shared links) mapped to the workflow that now holds their steps. */
    public function resolveGuideId($id)
    {
        $aliases = array(
            'create-class'     => 'nonwsq-registration',
            'assign-trainer'   => 'trainer-invitation',
            'take-attendance'  => 'lesson-delivery',
            'feedback'         => 'class-evaluation-subflow',
            'conduct-lesson'   => 'lesson-delivery',
        );
        $id = (string) $id;
        return isset($aliases[$id]) ? $aliases[$id] : $id;
    }

    /**
     * The sidebar icon of a workflow, the same as the ai-lms-tms sidebar shows for its twin
     * (lib/sop/sopSidebarItems.ts). A new workflow adds its line here.
     */
    public function guideIcon($id)
    {
        $icons = array(
            'registration'               => '🛒',
            'wsq-registration'           => '🏛️',
            'nonwsq-registration'        => '📋',
            'trainer-invitation'         => '📨',
            'trainer-assignment-subflow' => '🔁',
            'trainer-ranking-subflow'    => '⭐',
            'class-reschedule'           => '🔀',
            'class-withdrawal'           => '↩️',
            'pre-class-info'             => '📅',
            'lesson-delivery'            => '📚',
            'class-evaluation-subflow'   => '📝',
            'lms-course-reviews'         => '🌟',
            'certificate'                => '🎓',
            'certificate-request'        => '📜',
            'swda-personal-form'         => '👤',
            'swda-company-form'          => '🏢',
            'invoice-request'            => '🧾',
            'newsletter'                 => '📰',
            'blog'                       => '✍️',
            'testimonials'               => '💬',
            'lead-capture'               => '🎯',
            'reach-subscriber'           => '📣',
            'data-sanitisation'          => '🛡️',
        );
        return isset($icons[$id]) ? $icons[$id] : '📄';
    }

    /** A workflow's page data with the shared defaults. */
    protected function _guide($id, $title, $summary, $heading, $flowSummary, $alertsNote, array $nodes, $pageTitle = '')
    {
        return array(
            'id' => $id,
            'title' => $title,
            // Full name on the page (and the sidebar tooltip); the sidebar shows the short title.
            'page_title' => $pageTitle !== '' ? $pageTitle : $title . ' Agentic Workflow',
            'summary' => $summary,
            'flow' => array(
                'updated' => '18 Dec 2026',
                'heading' => $heading,
                'summary' => $flowSummary,
                'alerts_note' => $alertsNote,
                'recipients_form' => array(),
                'nodes' => $nodes,
            ),
        );
    }

    /**
     * Security → Data Sanitisation (user request 2026-12-26), the twin of ai-lms-tms
     * securityFlowPhases.ts. Code: Model/DataSanitisation.php; change both together.
     */
    protected function _dataSanitisationGuide()
    {
        $model  = Mage::getModel('mmd_workflowguides/dataSanitisation');
        $months = $model->months();
        $guide  = $this->_guide('data-sanitisation', 'Data Sanitisation',
            'Every Sunday 2 AM: the NRIC, phone number and date of birth of every order and enquiry older than ' . $months . ' months are masked.',
            'Automatic flow',
            'Every Sunday 2 AM: every order and enquiry made more than ' . $months . ' months ago keeps only the last 4 characters of an NRIC (S1234567D → ****567D) and of a phone number (91234567 → ****4567), and only the year of a date of birth (15/03/1985 → 1985). Trainers and staff are never masked. Cannot be undone.',
            'This workflow has no escalation and sends no email.',
            array(
                array('kind' => 'timer', 'who' => 'Scheduler', 'title' => 'Every Sunday, 2 AM', 'lines' => array(
                    'Checks every order and enquiry again, so each one is masked in the week it passes ' . $months . ' months',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Data Sanitisation switched on?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Nothing is masked',
                    'lines' => array('The run is recorded as skipped'),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Find the orders and enquiries older than ' . $months . ' months', 'lines' => array(
                    'Orders: counted from the day the order was placed, WSQ and non-WSQ',
                    'Class rosters: from the last day of the class',
                    'Leads and enquiries: from the day they came in, or from our last reply when that is later',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Has the class finished?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Left for a later run',
                    'lines' => array('An old order for a class still to come keeps its details until the class is over',
                        'A class date with a mistyped year (2916) holds nothing back'),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Mask the personal data', 'lines' => array(
                    'NRIC / FIN: S1234567D → ****567D',
                    'Phone: 91234567 or +65 9123 4567 → ****4567',
                    'Date of birth: the year only, 15/03/1985 → 1985',
                    'Also an NRIC or phone number typed in a name or message box of the order',
                    'Already masked values are left as they are; it cannot be undone',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Mask the copies too', 'lines' => array(
                    'Class rosters; reschedule, withdrawal, refund and appeal requests; affiliate referrals; old wish lists',
                    'The learner\'s own name, address book, LMS account and app profile, only when they have no newer order or class',
                    'A returning learner types their phone number again at checkout',
                    'Never masked: trainers and staff',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Mask old leads and enquiries', 'lines' => array(
                    'Course, corporate, customised training, franchise, course developer, SCTP and workplace learning enquiries',
                    'Trainer and job applications, course feedback forms, the course waitlist',
                    'The same phone number inside the message or our saved reply too; names and emails stay',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Run recorded', 'lines' => array(
                    'The Execution tab shows how many records each run sanitised',
                    'A part that failed shows this workflow as Stopped; the next run carries on',
                )),
            ),
            'Data Sanitisation Agentic Flow'
        );
        $guide['flow']['updated'] = '1 Jan 2027';
        return $guide;
    }

    /** Shared by the two SWDA form flows: the node drawn when the LMS did not take the form over. */
    protected function _swdaStaffEsc($what)
    {
        $teams = Mage::helper('mmd_email/teams');
        return $this->_emailEsc(
            'The LMS did not take the form: it is emailed to staff',
            'The email says why in its LMS row (switched off, LMS not reachable, the class is not in the LMS yet, an IBF class). ' . $what,
            $teams->emails('finance') ?: array(MMD_SwdaForm_Helper_Data::FALLBACK_TO),
            $teams->emails('operations')
        );
    }

    /**
     * WSQ Processes → SWDA Personal Form Submission (Singapore only; user request 2026-12-21): the
     * learner submits /swda-personal-form/; the form goes to the LMS, which runs it as its Website
     * Registration - Personal flow: class, TPGateway enrolment, trainer, and for SkillsFuture Credit the
     * proforma invoice (downloaded on the form's Thank-you page), the Claim ID and the invoice for the
     * net fee. Code: SwdaForm/controllers/IndexController.php, controllers/Personal/IndexController.php,
     * SwdaForm/Helper/Lms.php; ai-lms-tms pages/api/external/swda-form-submission.ts,
     * lib/orderIntake/swdaFormSubmission.ts.
     */
    protected function _swdaPersonalGuide()
    {
        $on = Mage::helper('mmd_swdaform/lms')->enabled() && Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        $guide = $this->_guide('swda-personal-form', 'SWDA Personal Form',
            'A learner submits the SWDA Personal Form: the LMS finds the class, enrols the learner on TPGateway, assigns the trainer, gives the proforma invoice for the SkillsFuture Credit claim, takes the Claim ID and sends the invoice for the net fee.',
            'Automatic flow',
            'Learner submits the SWDA Personal Form → sent to the LMS at once → class found → learner enrolled on TPGateway (enrolment ID) → added to the class, trainer assigned → SkillsFuture Credit? Yes: proforma invoice to download, learner submits the claim and enters the Claim ID, checked with SSG → invoice for the net fee.',
            'A form the LMS does not take is emailed To the Finance team, Cc the Operations team (Company Setting → Teams). Every other email of this flow is sent by the LMS.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'The learner submits the SWDA Personal Form', 'lines' => array(
                    'Website: /swda-personal-form/ (footer: Training Grant and Subsidy)',
                    'Course, start date, optional order number; name as in NRIC, NRIC/FIN, date of birth, nationality, mobile, email',
                    'Self or company sponsored; "Will you use SkillsFuture Credit?" (self sponsored only)',
                    'Every field is checked with the LMS\'s own rules, then the spam check',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Send the form to the LMS', 'lines' => $on
                    ? array(
                        'At once, while the learner waits on the page',
                        'A form with the order number of a website registration continues that order; any other form gets its own reference (FORM-######)',
                        'Nothing is stored on this website',
                    )
                    : array(
                        'Off on this site: the form is only emailed to staff',
                    )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'LMS took the form, class found?', 'escalate' => $this->_swdaStaffEsc(
                    'When the class was not found, the form waits in the LMS at Needs attention (Training Provider → Templates → Order Enrolment Emails → Recent orders): create the course run, and the flow carries on by itself.'
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'Find the learner and the class', 'lines' => array(
                    'The class of that course and start date in the LMS; a class only on TPGateway is brought in',
                    'The learner is looked up on the class by NRIC/FIN: one already enrolled is told so, and nothing is done twice',
                    'An IBF class: the LMS emails its IBF Personal Form (the IBF-STS questions) instead',
                )),
                array('kind' => 'subflow', 'who' => 'LMS', 'title' => 'Enrol the learner on TPGateway', 'lines' => array(
                    'TPGateway Enrolment Subflow: the SSG enrolment ID is saved on the learner',
                    'The result is emailed to the Finance and Operations teams; a refusal waits at Needs attention with the reason',
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'Add the learner to the class, assign the trainer', 'lines' => array(
                    'The learner is on the class roster and the LMS Admin Calendar; the Google Calendar guest is added',
                    'A class with no trainer starts Trainer Assignment (invitation by email and WhatsApp)',
                )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'Use SkillsFuture Credit?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'Proforma invoice, claim and Claim ID',
                    'lines' => array(
                        'Proforma Invoice Subflow: made when the form is submitted; the Thank-you page shows it for download (and the LMS emails it)',
                        'The learner submits the SkillsFuture Credit claim on MySkillsFuture with the proforma invoice',
                        'The learner enters the Claim ID on the same page (or replies to the email): checked with SSG, the amount read from the claim',
                        'SSG not reachable: the Claim ID is recorded for Finance to confirm',
                        'The enrolment never waits for the claim; the invoice does',
                    ),
                )),
                array('kind' => 'end', 'who' => 'LMS', 'title' => '✉ Invoice for the net fee', 'lines' => array(
                    'Course fee less the grant and the SkillsFuture Credit claimed, with GST: sent to the learner from QuickBooks',
                    'A company-sponsored learner: the company is invoiced (Company Invoice Subflow)',
                )),
            ),
            'SWDA Personal Form Submission Agentic Flow'
        );
        $guide['flow']['updated'] = '21 Dec 2026';
        return $guide;
    }

    /**
     * WSQ Processes → SWDA Company Form Submission (Singapore only; user request 2026-12-21): the company
     * contact submits /swda-company-form/ with the learners and the supporting documents; the LMS runs it
     * as its Website Registration - Company flow: documents checked, learners enrolled on TPGateway, added
     * to the class, trainer assigned, Enhanced SFEC, company invoice for the net fee. Code as the
     * Personal flow, plus ai-lms-tms lib/orderIntake/companySubmission.ts.
     */
    protected function _swdaCompanyGuide()
    {
        $on = Mage::helper('mmd_swdaform/lms')->enabled() && Mage::getSingleton('courses/lmsOrderPush')->lmsConnection();
        $guide = $this->_guide('swda-company-form', 'SWDA Company Form',
            'A company contact submits the SWDA Company Form: the LMS checks the supporting documents, enrols the learners on TPGateway, adds them to the class, assigns the trainer, checks the Enhanced SFEC and sends the company invoice for the net fee.',
            'Automatic flow',
            'Company contact submits the SWDA Company Form with the documents → sent to the LMS at once → supporting documents checked → learners enrolled on TPGateway (enrolment IDs) → added to the class, trainer assigned → Enhanced SFEC? → company invoice for the net fee.',
            'A form the LMS does not take is emailed To the Finance team, Cc the Operations team, with the documents attached (Company Setting → Teams). Every other email of this flow is sent by the LMS.',
            array(
                array('kind' => 'start', 'who' => 'Company', 'title' => 'The contact person submits the SWDA Company Form', 'lines' => array(
                    'Website: /swda-company-form/ (footer: Training Grant and Subsidy)',
                    'Course, start date, optional order number; company name, UEN and contact person',
                    'Up to ' . MMD_SwdaForm_Helper_Data::MAX_LEARNERS . ' learners, each with NRIC/FIN, date of birth, qualification, mobile and email',
                    'Supporting documents (CPF report, payslip, letter of employment), the kind ticked; Enhanced SFEC; declarations',
                    'PDF, DOCX, XLSX or images. A company whose network blocks uploads ticks that it will send the documents after the form',
                    'The LMS gives every company its own Google Drive folder, <Course Run ID>_<Company Name>: anyone with the link can add files. The link shows after Submit',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Send the form and documents to the LMS', 'lines' => $on
                    ? array(
                        'At once, while the contact person waits on the page',
                        'A form with the order number of a website registration continues that order; any other form gets its own reference (FORM-######)',
                        'Nothing is stored on this website',
                    )
                    : array(
                        'Off on this site: the form is only emailed to staff',
                    )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'LMS took the form, class found?', 'escalate' => $this->_swdaStaffEsc(
                    'Enrol the learners from the email and its attached documents, or create the course run in the LMS and ask the company to submit again.'
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'Check the supporting documents', 'lines' => array(
                    'The documents are saved to the class\'s Google Drive folder and read',
                    'Each learner needs a document showing the company name, the name as per NRIC and the last 4 NRIC characters',
                    'The form and the result of the check are emailed to the Finance and Operations teams',
                )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'Documents cover every learner?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Staff verify the documents',
                    'lines' => array(
                        'The learners wait in the LMS (Company Application) until staff confirm the documents or ask the company for more',
                        'Documents that come by email always wait here',
                        'Once confirmed, the flow carries on from the next step',
                    ),
                )),
                array('kind' => 'subflow', 'who' => 'LMS', 'title' => 'Enrol the learners on TPGateway', 'lines' => array(
                    'TPGateway Enrolment Subflow, employer sponsored: each learner\'s SSG enrolment ID is saved',
                    'The result is emailed to the Finance and Operations teams; a refusal waits at Needs attention with the reason',
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'Add the learners to the class, assign the trainer', 'lines' => array(
                    'The learners are on the class roster and the LMS Admin Calendar; the Google Calendar guests are added',
                    'A class with no trainer starts Trainer Assignment (invitation by email and WhatsApp)',
                )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'Enhanced SFEC?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'Enhanced SFEC Subflow',
                    'lines' => array(
                        'The company ticked that it will claim its Enhanced SFEC: the LMS sends the SFEC form and claim guide',
                        'The invoice shows the Enhanced SFEC',
                    ),
                )),
                array('kind' => 'end', 'who' => 'LMS', 'title' => '✉ Company invoice for the net fee', 'lines' => array(
                    'Company Invoice Subflow: course fees less each learner\'s grant, with GST, sent to the contact person from QuickBooks',
                )),
            ),
            'SWDA Company Form Submission Agentic Flow'
        );
        $guide['flow']['updated'] = '21 Dec 2026';
        return $guide;
    }

    /**
     * Finance → Invoice Request (Singapore only; user request 2026-12-21): someone asks for an invoice, by
     * email or by choosing an invoice at checkout. Personal or company, then WSQ or non-WSQ: a WSQ (TGS-)
     * request triggers the LMS (the website order, or the SWDA Personal / Company Form), which enrols and
     * invoices; a non-WSQ (C code) invoice is made here from the order.
     * Code: Courses/Model/LmsOrderPush.php, SwdaForm/Helper/Lms.php, QuickBooks/Model/Invoice.php and
     * Model/Observer.php (the order page button). The email reply is not in this repo: n8n "Email
     * Automation v8", node "Auto Reply (Invoice Request)"; change this chart when that reply changes.
     */
    protected function _invoiceRequestGuide()
    {
        $qb    = Mage::helper('mmd_quickbooks');
        $ready = $qb->isReady();
        $guide = $this->_guide('invoice-request', 'Invoice Request',
            'Someone asks for an invoice: personal or company, WSQ or non-WSQ. A WSQ request goes to the LMS, which enrols the learners and sends the invoice; a non-WSQ invoice is made here from the order.',
            'Invoice request flow',
            'Invoice requested (email or website order) → personal or company? → WSQ (TGS-) course? Yes: handed to the LMS (website order, SWDA Personal Form or SWDA Company Form), which enrols and invoices. No: staff create the QuickBooks invoice from the order here → sent to the learner or company.',
            'The escalation is a message on the order page. The WSQ invoices and their alerts are sent by the LMS.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'An invoice is requested', 'lines' => array(
                    'By email: the request is recognised and answered at once with the three choices: WSQ personal, WSQ company, non-WSQ',
                    'On the website: the order is placed with an invoice as its payment option (Invoice for Nett Fee, Invoice for Full Payment, Company Invoicing)',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Personal or company?', 'next' => 'Personal', 'side' => array(
                    'label' => 'Company',
                    'title' => 'The company is billed',
                    'lines' => array(
                        'Website order: the course\'s Sponsorship says Employer-Sponsored; Self-Sponsored is personal',
                        'Email: the company picks the company choice in the reply',
                        'Then the same WSQ check as a personal request',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'WSQ course (TGS- code)?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'Handed to the LMS',
                    'lines' => array(
                        'Website order: sent to the LMS the moment it is placed; no form is needed to start',
                        'Email, personal: the reply links the SWDA Personal Form (with SkillsFuture Credit, the proforma invoice is ready to download once it is submitted)',
                        'Email, company: the reply links the SWDA Company Form (learners and supporting documents)',
                        'Submitting the form triggers the LMS: enrolment on TPGateway, class and trainer, then the invoice for the net fee',
                        'No WSQ invoice is made on this website; IBF and CASL courses have TGS- codes too',
                    ),
                    'opens' => array(
                        'swda-personal-form' => 'Open SWDA Personal Form',
                        'swda-company-form'  => 'Open SWDA Company Form',
                        'wsq-registration'   => 'Open WSQ Registration',
                    ),
                )),
                array('kind' => 'process', 'who' => 'Staff', 'title' => 'Find the non-WSQ order', 'lines' => array(
                    'Sales → Registrations: the invoice is always made from an order',
                    'Email: the reply asks for the order number and the name and address to bill; staff are copied on the reply',
                )),
                array('kind' => 'process', 'who' => 'Staff', 'title' => 'Create QuickBooks Invoice', 'lines' => $ready
                    ? array(
                        'The button on the order page. Staff press it: no invoice is made by itself',
                        'Company: billed to the company name on the order. Personal: billed to the learner',
                        'One line per course at the full fee less any discount, with GST; the order number is in the Purchase Order # field',
                        'One invoice per order: pressing again never makes a second one',
                    )
                    : array(
                        'Off on this site: QuickBooks is not set up (Company Setting → Integrations → QuickBooks)',
                    )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Invoice created?', 'escalate' => $this->_screenEsc(
                    'QuickBooks did not make the invoice',
                    'Read the reason on the order page: usually the course is not a QuickBooks product yet. Add it in QuickBooks, or set a default product in Company Setting → Integrations → QuickBooks, then press the button again. An order that also has a WSQ course has no button: make its non-WSQ invoice in QuickBooks by hand.',
                    'Shown on the order page to the staff member who pressed the button'
                )),
                array('kind' => 'end', 'who' => 'Staff', 'title' => 'Invoice sent to the learner or company', 'lines' => array(
                    'The order page then shows QuickBooks Invoice with its number: click it to download the PDF',
                    'Staff send the PDF, or send the invoice from QuickBooks; this website does not email it',
                    'The invoice number is written in the order history',
                )),
            ),
            'Invoice Request Agentic Flow'
        );
        $guide['flow']['updated'] = '21 Dec 2026';
        return $guide;
    }

    /**
     * Training → Withdrawal (user request 2026-12-21): a learner withdraws from a class on the
     * Withdrawal Form. A WSQ (TGS-) class: the LMS takes the learner off the class and keeps the
     * record; a non-WSQ (C code) class: done and recorded here. A class nobody is left in is cancelled
     * and its calendar events removed (Google emails nobody). Every withdrawal alerts the Finance team,
     * Cc the Operations team, with the refund amount and the class details; no money moves here.
     * Code: Refund/Model/Service.php, Refund/controllers/AjaxController.php,
     * RoleManager/Model/Cron/GoogleCalendarSync.php (removeGuest, removeClassEvents);
     * ai-lms-tms pages/api/external/withdrawal-request.ts. MY and GH sell non-WSQ courses only.
     */
    protected function _withdrawalGuide()
    {
        $isSg  = Mage::helper('mmd_workflowguides/status')->isSg();
        $teams = Mage::helper('mmd_email/teams');
        $fin   = $teams->emails('finance');
        $ops   = $teams->emails('operations');
        $list  = function (array $emails) { return $emails ? implode(', ', $emails) : 'nobody yet (Company Setting → Teams)'; };

        $nodes = array(
            array('kind' => 'start', 'who' => 'Learner', 'title' => 'The learner asks to withdraw', 'lines' => array(
                'Website: Withdrawal Form. The learner proves their email with a one-time code and picks the class',
                'Only classes that have not started. The form shows the order number and amount; the learner gives the amount paid and the amount to refund',
            )),
            array('kind' => 'process', 'who' => 'This system', 'title' => 'Record the request', 'lines' => array_values(array_filter(array(
                'Class Management → Withdrawal & Refund Requests: learner, course, class, order, amount paid, refund amount',
                'With what the order says: this learner\'s share, the amount paid on record and the payment option',
                $isSg ? 'A WSQ withdrawal\'s record is kept in the LMS (Reschedule & Cancel → Website requests); the row here is what was sent' : '',
                'Status New until it is carried out; then Success, Pending (waiting for the LMS) or Failed',
            )))),
        );
        if ($isSg) {
            $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'WSQ class (TGS- code)?', 'next' => 'No', 'side' => array(
                'label' => 'Yes',
                'title' => 'The LMS takes the learner off the class',
                'lines' => array(
                    'Sent to the LMS at once: the LMS Withdrawal Subflow cancels the learner\'s TPGateway enrolment, then takes them off the class (so its Admin Calendar) and its Google Calendar events',
                    'Class with no learner left: the LMS cancels it and removes its events from the LMS Admin Calendar and Google Calendar; Google emails nobody',
                    'TPGateway refuses the cancel: the withdrawal goes on and What Happened says so; staff cancel it in the LMS',
                    'A learner marked present, or a class that has started, is not changed: the request is Failed and staff decide',
                    'The LMS does not answer: the request is Pending and sent again every hour (24 times at most)',
                    'The LMS then cancels the learner\'s SkillsFuture Credit claim and the net fee, grant and SkillsFuture Credit invoices, and sends the learner one email with every number, the refund requested, other dates and the course link',
                    'Then the same alert and status Success as below. This website sends its own confirmation only when the LMS says it will not',
                ),
            ));
        }
        $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Take the learner off the class', 'lines' => array(
            'Non-WSQ (C code) class: the learner is removed from the class list, so from the Admin Calendar',
            'Within a minute the learner is off the class\'s ' . ($this->_lmsCalendar() ? 'entry on the LMS Admin Calendar and its ' : '') . 'Google Calendar events; Google emails nobody',
            'The order itself is not changed: Finance cancels or refunds it',
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Class still has learners?', 'next' => 'Yes', 'side' => array(
            'label' => 'No',
            'title' => 'Cancel the class',
            'lines' => array(
                'The class is removed: it leaves the Admin Calendar and All Classes, and its open trainer invitation ends',
                'Within a minute ' . ($this->_lmsCalendar() ? 'the class is off the LMS Admin Calendar and ' : '') . 'the Google Calendar event of every class day is deleted; Google emails nobody',
                'The course\'s date stays on the website: a new order for it forms a new class',
                'A class that had a trainer: within a minute the trainer is emailed that the class is cancelled, Cc the Operations team: ' . $list($ops),
            ),
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'Staff', 'title' => '✉ Withdrawal alert to Finance and Operations', 'lines' => array(
            'Sent for every withdrawal: refund needed or not, the amount to refund, the amount paid, the order and its payment option',
            'The class details (course, code, class, dates), the status and what was done',
            'To the Finance team: ' . $list($fin),
            'Cc the Operations team: ' . $list($ops),
            'Finance checks the payment and makes the refund; nothing is refunded by the system',
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Learner off the class?', 'escalate' => $this->_emailEsc(
            'The withdrawal was not completed',
            'The alert says Received or Failed. Open Class Management → Withdrawal & Refund Requests and read What Happened. Fix the cause and click Withdraw Now, or remove the learner from the class page and Close the request.',
            $fin, $ops
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ Withdrawal confirmation to the learner', 'lines' => array(
            'Course title, course code, class ID, class date, order number, the amount paid, the refund requested and the course link for another date',
            'Finance replies about any refund within 7 working days',
        ));
        $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Status: Success', 'lines' => array(
            'The request shows Success in Withdrawal & Refund Requests, with what was done',
        ));

        $guide = $this->_guide('class-withdrawal', 'Withdrawal',
            'A learner withdraws from a class: the learner is taken off the class, an emptied class is cancelled, and Finance and Operations are told the refund amount and the class details.',
            'Automatic flow',
            'Learner asks on the website → request recorded → '
            . ($isSg ? 'WSQ (TGS-) class? Yes: the LMS takes the learner off the class and keeps the record. No: ' : '')
            . 'taken off the class here → class has no learner left: cancelled, removed from the Admin Calendar and Google Calendar (no Google email) → alert To Finance, Cc Operations, with the refund amount and class details → one email to the learner → status Success.',
            'Every withdrawal emails the Finance team, Cc the Operations team. The escalation is that same email when the withdrawal was not completed. The teams are set in Company Setting → Teams.',
            $nodes,
            'Class Withdrawal Agentic Flow'
        );
        $guide['flow']['updated'] = '2 Jan 2027';
        return $guide;
    }

    /**
     * Training → Reschedule (user request 2026-12-20): a learner moves to another class date. A WSQ
     * (TGS-) class is moved by the LMS, a non-WSQ (C code) class here; the new class gets a trainer
     * through Trainer Assignment when it has none; an old class nobody is left in is cancelled and
     * its calendar events removed (Google emails nobody); the learner gets a confirmation, Cc the
     * Finance and Operations teams; the request is recorded with status Success.
     * Code: Reschedule/Model/Service.php, Reschedule/controllers/AjaxController.php,
     * RoleManager/Model/Cron/GoogleCalendarSync.php (removeGuest, removeClassEvents);
     * ai-lms-tms pages/api/external/reschedule-request.ts. MY and GH sell non-WSQ courses only.
     */
    protected function _rescheduleGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $isSg   = $status->isSg();
        $teams  = Mage::helper('mmd_email/teams');
        $fin    = $teams->emails('finance');
        $ops    = $teams->emails('operations');
        $list   = function (array $emails) { return $emails ? implode(', ', $emails) : 'nobody yet (Company Setting → Teams)'; };
        $manual = Mage::getStoreConfig('mmd_reschedule/automation/non_wsq_mode') === 'manual';
        $cfOn   = Mage::getStoreConfig('mmd/class_formation/enabled');
        $existingOnly = $cfOn !== null && $cfOn !== '' && !(int) $cfOn;
        $autoInvite   = $status->autoInviteOn();

        $nodes = array(
            array('kind' => 'start', 'who' => 'Learner', 'title' => 'The learner asks to reschedule', 'lines' => array(
                'Website: Class Reschedule Request. The learner proves their email with a one-time code, picks the class and the new date',
                'Only classes that have not started; only the course\'s open dates are offered (a full class is not)',
                'A learner whose class is not listed types the course, the original start date and the new date by hand',
            )),
            array('kind' => 'process', 'who' => 'This system', 'title' => 'Record the request', 'lines' => array(
                'Class Management → Reschedule Requests: learner name, email, course title, course code, original start date, new start date',
                'Status New until it is carried out; then Success, Pending (waiting for the LMS) or Failed',
            )),
        );
        if ($isSg) {
            $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'WSQ class (TGS- code)?', 'next' => 'No', 'side' => array(
                'label' => 'Yes',
                'title' => 'The LMS moves the learner',
                'lines' => array(
                    'Every WSQ request is sent to the LMS at once, whether a class was picked or the details were typed',
                    'Typed details: the LMS finds the learner\'s class and, from this website\'s schedule, the class for the date asked ("April": the class of that month, weekend to weekend, weekday to weekday). No such date: staff are emailed to choose',
                    'New date with no course run on TPGateway: the LMS creates the run and its sessions; the request is Pending and asked again every hour until it is published',
                    'The LMS moves the learner to the new class on TPGateway, on its class list (Admin Calendar) and on the Google Calendar events',
                    'New class with no trainer: the LMS starts its Trainer Assignment',
                    'Old class with no learner left: the LMS cancels it and removes its events from the LMS Admin Calendar and Google Calendar; Google emails nobody',
                    'The LMS does not answer: the request is Pending and sent again every hour (24 times at most)',
                    'Then the same confirmation email and status Success as below',
                ),
            ));
        }
        $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Move the learner to the new class', 'lines' => array_values(array_filter(array(
            'Non-WSQ (C code) class: the learner leaves the old class and joins the class of the new date, with the same learner details',
            'Details typed by hand (no class picked): the request stays New and staff are emailed to move the learner from the class page',
            $existingOnly
                ? 'This site only moves a learner into a class that already exists (bookings do not form classes here)'
                : 'No class on the new date yet: it is created, with the old class\'s times and class type, and gets its Class ID',
            'Within a minute ' . ($this->_lmsCalendar() ? 'both classes are up to date on the LMS Admin Calendar, and ' : '') . 'the learner is a guest on the new class\'s Google Calendar events and off the old ones; Google emails nobody',
            $manual ? 'Switched to Manual on this site: the request waits as New until staff click Reschedule Now (Reschedule Requests)' : '',
        ))));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Learner moved?', 'escalate' => $this->_emailEsc(
            'The reschedule was not completed',
            'Open Class Management → Reschedule Requests and read What Happened. Fix the cause and click Reschedule Now, or move the learner from the class page and Close the request.',
            array_merge($fin, $isSg ? array(MMD_Reschedule_Model_Service::EXTRA_TO) : array()), $ops
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'New class has a trainer?', 'next' => 'Yes', 'side' => array(
            'label' => 'No',
            'title' => 'Trainer Assignment Subflow',
            'opens' => 'trainer-assignment-subflow',
            'lines' => array(
                $autoInvite
                    ? 'Started within a minute or two: the course\'s approved trainers are invited one at a time, in rank order, until one accepts'
                    : 'Automated Invitations is OFF on this site: staff click Send Invitation for the class',
                'The class is Pending until a trainer accepts, then Confirmed',
            ),
        ));
        $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'Old class still has learners?', 'next' => 'Yes', 'side' => array(
            'label' => 'No',
            'title' => 'Cancel the old class',
            'lines' => array(
                'The old class is removed: it leaves the Admin Calendar and All Classes, and its open trainer invitation ends',
                'Within a minute ' . ($this->_lmsCalendar() ? 'the class is off the LMS Admin Calendar and ' : '') . 'the Google Calendar event of every class day is deleted; Google emails nobody',
                'The course\'s date stays on the website: a new order for it forms a new class',
                'A class that had a trainer: within a minute the trainer is emailed that the class is cancelled, Cc the Operations team: ' . $list($ops),
            ),
        ));
        $nodes[] = array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ Reschedule confirmation to the learner', 'lines' => array(
            'Course title, course code, original start date and new start date',
            'Cc the Finance team: ' . $list($fin),
            'Cc the Operations team: ' . $list($ops),
        ));
        $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Status: Success', 'lines' => array(
            'The request shows Success in Reschedule Requests, with what was done',
            'The new class\'s emails follow as for any learner (Pre Class Info)',
        ));

        $guide = $this->_guide('class-reschedule', 'Reschedule',
            'A learner moves to another class date: the learner is moved, the new class gets a trainer, an emptied old class is cancelled, and the learner gets a confirmation.',
            'Automatic flow',
            'Learner asks on the website → request recorded → '
            . ($isSg ? 'WSQ (TGS-) class? Yes: always sent to the LMS, which finds the classes (the new one from this website\'s schedule) and moves the learner. No: ' : '')
            . 'moved to the new class here → new class has no trainer: Trainer Assignment → old class has no learner left: cancelled, removed from the Admin Calendar and Google Calendar (no Google email) → confirmation to the learner, Cc Finance and Operations → status Success.',
            'The escalation is an email To the Finance team, Cc the Operations team, when a reschedule is not completed. The teams are set in Company Setting → Teams.',
            $nodes,
            'Class Reschedule Agentic Flow'
        );
        $guide['flow']['updated'] = '21 Dec 2026';
        return $guide;
    }

    /**
     * Training → Certificate Request (SG; user request 2026-12-29). Code: Certificate/Model/RequestService.php; the
     * WSQ half runs on the LMS (its Certificate Request Agentic Flow). Change the chart with the code.
     */
    protected function _certificateRequestGuide()
    {
        $cert = Mage::helper('mmd_certificate');
        $pct  = $cert->attendanceThresholdPct();
        $ops  = Mage::helper('mmd_email/teams')->emails('operations');
        $esc  = function ($title, $action) use ($ops) { return $this->_emailEsc($title, $action, $ops, array()); };
        $guide = $this->_guide('certificate-request', 'Certificate Request',
            'A learner asks for their certificate on the website: the class is checked and the certificate is emailed at once.',
            'Automatic flow',
            'Certificate Request form → WSQ course: the LMS finds the class, checks it and emails the certificate → non-WSQ course: the same here → anything that does not fit goes to the Operations team with the reason.',
            'The learner is never told on the page whether a match was found. A request left for the Operations team is tried again every evening for 60 days, so correcting the class is enough.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'The learner submits the Certificate Request form', 'lines' => array(
                    'Website: footer and Enquiries menu, Learner Support → Certificate Request',
                    'The link is also in the automatic reply to every email that asks for a certificate',
                    'Name, email, course title, course code, course start date, course end date',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Non-WSQ course (C code)?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No, WSQ',
                    'title' => 'The LMS takes the request',
                    'lines' => array(
                        'Sent at once, and every hour while the LMS cannot be reached (staff are emailed at the 3rd try)',
                        'The LMS finds the class, checks it and emails the certificate; its runs are listed on the Execution tab',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Learner found on the class?', 'next' => 'Yes',
                    'lines' => array('By the email on the class roster, else by full name, with the course code and dates'),
                    'escalate' => $esc('No learner, or more than one, fits the request',
                        'Check with the learner which class they attended, add them to it if they are missing, then send the certificate from the class\'s Certificate page.')),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Class has ended?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Waits for the class to end',
                    'lines' => array('Looked at again every evening after 19:00'),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Attendance ' . $pct . '% or more?', 'next' => 'Yes',
                    'lines' => array('A certificate already issued is simply sent again'),
                    'escalate' => $esc('The attendance on record is below ' . $pct . '%, or there is none',
                        'Correct the attendance if the learner was there: the certificate then goes out that evening. Or send it from the class\'s Certificate page.')),
                array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ Certificate made and emailed', 'opens' => array('certificate' => 'Open the Certificate Subflow'), 'lines' => array(
                    $cert->certificateName() . ', to the email registered for the class only, never to another address typed on the form',
                    'The name and dates come from the class, not from the form; not sent twice within 24 hours',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Sent?', 'next' => 'Yes',
                    'escalate' => $esc('The certificate could not be made or sent',
                        'Open the class\'s Certificate page and send it again; the reason is in the email and on the Execution tab.')),
                array('kind' => 'end', 'who' => 'Learner', 'title' => 'The learner has the certificate', 'lines' => array()),
            ),
            'Certificate Request Agentic Flow'
        );
        $guide['flow']['updated'] = '29 Dec 2026';
        return $guide;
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
        $cert = Mage::helper('mmd_certificate');
        $bcc  = $cert->certificateBcc();
        return $this->_guide('certificate', 'Certificate',
            'The ' . $cert->certificateName() . ' for non-WSQ classes: sent at 18:30 after the class, or by hand. Learners can also download it themselves.',
            'Automatic flow',
            ($site === 'MY'
                ? 'Trainer confirms the final attendance → daily 18:30: confirmations of the last 7 days'
                : 'Class ends → daily 18:30: classes ended in the last 7 days')
            . ' → auto-send on? → attendance at or above ' . $pct . '% → certificate made and emailed → a failed send shows "Send failed, select to retry" on the Class Certificate page.',
            'No email is sent to staff when a certificate fails: the learner shows "Send failed, select to retry" on the Class Certificate page. The Execution tab shows the reason.',
            array(
                array('kind' => 'start', 'who' => 'This system', 'title' => 'The class ends', 'lines' => array(
                    'Attendance is marked (Take Attendance workflow)',
                    'Non-WSQ (C code) classes only: WSQ, CASL and IBF certificates come from the LMS',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 18:30', 'lines' => array(
                    $site === 'MY'
                        ? 'Classes whose trainer confirmed the final attendance in the last 7 days'
                        : 'Classes that ended in the last 7 days, with someone present and not yet issued',
                    'A send that failed is tried again at each 18:30 run inside those 7 days',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Auto-send on?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Staff send them by hand',
                    'lines' => array(
                        'Auto-send is ' . ($auto ? 'ON' : 'OFF') . ' on this site',
                        'Class page → Certificate: Send to All or Send Selected (no attendance check' . ($site === 'MY' ? ', except in Malaysia' : '') . ')',
                        'Partner sites paying per learner: certificates are released when the class fee is marked paid',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Attendance ' . $pct . '% or more?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'No certificate for this learner',
                    'lines' => array(
                        $site === 'MY'
                            ? 'A learner below ' . $pct . '% gets none: Malaysia refuses it by hand too'
                            : 'A learner below ' . $pct . '% gets none automatically; staff can still send one by hand',
                        $site === 'MY'
                            ? 'Malaysia: counted in training minutes, after the timetable and the trainer\'s final confirmation'
                            : 'The threshold is set in Class Certificate settings (default 60%)',
                    ),
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ Certificate made and emailed', 'lines' => array(
                    'PDF ' . $cert->certificateName() . ' signed by Dr. Alfred Ang, emailed to the learner',
                    'Reply-To ' . $cert->certificateReplyTo() . ($bcc ? '; Bcc ' . implode(', ', $bcc) : ''),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Sent?', 'escalate' => $this->_screenEsc(
                    'The certificate could not be made or sent',
                    'Open the class\'s Certificate page, tick the learner marked "Send failed, select to retry" and click Send Selected (the next 18:30 run also retries it within 7 days).',
                    'No email: "Send failed" on the Class Certificate page; the reason is in the Execution tab')),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Done', 'lines' => array(
                    'The certificate is on the learner\'s account and in the mobile app',
                    'From 18:30 on the last day, a learner with the attendance can also download it from Certificate History or the app, emailed or not: made when asked, nothing saved',
                )),
            ),
            'Certificate Subflow'
        );
    }

    /**
     * Marketing → Reach Subscriber (every site; user request 2026-12-21): the email of each website
     * registration and enquiry goes to this site's list on Hostinger Reach. SG, MY and GH share one Reach
     * profile; the site tag (mmd_marketing/reach/lead_tag_uuid) keeps their lists apart.
     * Code: Marketing/Helper/Reach.php (mirrorLead, junkReason), Marketing/Model/Cron/Reach.php (syncOrders),
     * Marketing/Helper/Mailerlite.php (subscribeLead), Courses/controllers/Api/SubscriberController.php; on the
     * LMS side lib/marketing/reachLeadSync.ts.
     */
    protected function _reachSubscriberGuide()
    {
        $isSg  = Mage::helper('mmd_workflowguides/status')->isSg();
        $names = array('SG' => 'Singapore', 'MY' => 'Malaysia', 'GH' => 'Ghana');
        $cc    = Mage::helper('mmd_mobileapi')->countryCode();
        $site  = isset($names[$cc]) ? $names[$cc] : $cc;
        $start = array(
            'Registration: any order on this website, WSQ or non-WSQ; the email of the person who registered',
            'Enquiry form: Contact Us, Corporate Training, Customised Training, Franchise, Job Application, Classroom Rental, Course Development, Workplace Learning, SCTP',
            'Enquiry email: read by n8n, which passes the sender on',
        );
        if ($isSg) {
            $start[] = 'WSQ leads in the LMS: Direct Applications, SWDA forms and new learner accounts (same address)';
        }
        $guide = $this->_guide('reach-subscriber', 'Reach Subscriber',
            'Every website registration and enquiry: the email joins the ' . $site . ' subscriber list on Hostinger Reach, which gets the newsletter.',
            'Automatic flow',
            'Registration or enquiry → allowed on the list? (government and role mailboxes are skipped) → sent to Hostinger Reach → unsubscribed before? Yes: stays unsubscribed; No: on the ' . $site . ' list.',
            'This workflow sends no email. The Execution tab shows each result.',
            array(
                array('kind' => 'start', 'who' => 'Learner or visitor', 'title' => 'A registration or an enquiry arrives', 'lines' => $start),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'May the address join the list?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Skipped',
                    'lines' => array(
                        'Government addresses (gov.sg)',
                        'Role and no-reply mailboxes: admin, info, enquiry, noreply and the like',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Send the email to Hostinger Reach', 'lines' => array(
                    'An enquiry form: the moment it is submitted, with the name',
                    'A registration: every hour at 40 minutes past, so checkout never waits for Reach; a failed run is sent again the next hour',
                    'Tagged with the site (' . $site . ') and where it came from, such as src-order or src-lead',
                    'A form Reach did not accept is logged and not sent again; the enquiry itself is still saved and emailed to staff',
                )),
                array('kind' => 'decision', 'who' => 'Hostinger Reach', 'title' => 'Unsubscribed before?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'Stays unsubscribed',
                    'lines' => array(
                        'Reach never overwrites a contact it already has',
                    ),
                )),
                array('kind' => 'end', 'who' => 'Hostinger Reach', 'title' => 'On the ' . $site . ' subscriber list', 'lines' => array(
                    'Gets the ' . $site . ' newsletters only: the site tag keeps the Singapore, Malaysia and Ghana lists apart',
                    'Every newsletter has an unsubscribe link',
                )),
            )
        );
        $guide['flow']['updated'] = '21 Dec 2026';
        return $guide;
    }

    /** "Singapore", "Malaysia" or "Ghana": the site the page is on. */
    protected function _siteName()
    {
        $names = array('SG' => 'Singapore', 'MY' => 'Malaysia', 'GH' => 'Ghana');
        $cc    = Mage::helper('mmd_mobileapi')->countryCode();
        return isset($names[$cc]) ? $names[$cc] : $cc;
    }

    /** "To a, b" for a chart line, or what happens when the list is empty. */
    protected function _toLine(array $emails, $none)
    {
        return $emails ? 'To ' . implode(', ', $emails) : $none;
    }

    /**
     * Marketing → Newsletter (user request 2026-12-22), every site: the agentic flyer pipeline. A course
     * is picked, the flyer is drawn and QA-checked, a reviewer approves it, and it is booked for the next
     * send day and sent to this site's subscriber list. Code: Marketing/Model/Cron/Flyer.php (propose,
     * ensureSlotCovered, sendForReview, qaGate, followUp, scheduleApproved, markBlastedByCampaign),
     * Marketing/Helper/Blastguard.php (send days, weekly cap, reviewers), Marketing/Model/Cron/Reach.php
     * (sendDue), RoleManager/controllers/Adminhtml/MarketingnewsletterController.php (approve, changes).
     */
    protected function _newsletterGuide()
    {
        $g         = Mage::helper('mmd_marketing/blastguard');
        $site      = $this->_siteName();
        $days      = $g->sendDaysLabel();
        $max       = $g->maxPerWeek();
        $sender    = Mage::helper('mmd_marketing/reach')->isPrimary() ? 'Hostinger Reach' : 'MailerLite';
        $reviewers = $g->reviewers();
        $guide = $this->_guide('newsletter', 'Newsletter',
            'A course flyer for the ' . $site . ' subscriber list, ' . $days . ' at 08:00: the course is picked, the flyer drawn and checked, a reviewer approves it, then it is sent.',
            'Automatic flow',
            'Course picked (queue first) → flyer drawn and QA-checked → approval email to the reviewers → approved? Changes: drawn again and re-sent. Approved: booked for the next ' . $days . ' at 08:00 and posted to LinkedIn and Facebook → sent by ' . $sender . ' to the ' . $site . ' list.',
            'This workflow sends no alert to staff: the reviewers get the approval email and one reminder. A held, expired or failed flyer shows on its card on Marketing → Email Marketing, and in the Execution tab.',
            array(
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Monday and Thursday at 10:00', 'lines' => array(
                    'A flyer is proposed for the next free send day: ' . $days . ' at 08:00, ' . $site . ' time',
                    'At most ' . $max . ' flyer' . ($max === 1 ? '' : 's') . ' a week, and never two awaiting approval at once',
                    'Sunday and Wednesday at 10:00: a send day with nothing booked and nothing awaiting approval gets a flyer too, so no send day is missed',
                    'Staff can also start one at once with Run Now on Marketing → Email Marketing',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Pick the course', 'lines' => array(
                    'First the course at the top of the queue on Marketing → Email Marketing, with its brief (wording, colours, class date)',
                    'Else the most popular course with a class 7 to 21 days away, not sent in the last 30 days',
                    'The Sunday and Wednesday pick: ' . ($g->isPartnerSite()
                        ? 'a course from this site\'s focus categories, the category sent longest ago first'
                        : 'a WSQ course from Free AI Subscription courses, not sent in the last 30 days'),
                )),
                array('kind' => 'process', 'who' => 'AI', 'title' => 'Design the flyer', 'lines' => array(
                    'Drawn from the course page: title, fee, class dates' . ($g->isPartnerSite() ? '' : ' and funding'),
                    'The AI writes the copy and follows the brief',
                    'QA check: an AI reviewer checks that every point of the brief and every requested change is in the flyer, with one repair try',
                )),
                array('kind' => 'decision', 'who' => 'AI', 'title' => 'QA check passed?', 'escalate' => $this->_screenEsc(
                    'The flyer is held',
                    'Open Marketing → Email Marketing, read what is missing on the flyer\'s card, then request changes or edit the brief. With no newsletter booked at all, the flyer is emailed to the reviewers anyway, the misses flagged.',
                    'No email: the flyer\'s card shows it is held and what is missing')),
                array('kind' => 'process', 'who' => 'This system', 'title' => '✉ Approval email to the reviewers', 'lines' => array(
                    $this->_toLine($reviewers, 'No reviewer is set on this site, so no flyer can be approved by email'),
                    'The email shows the flyer with Approve and Request changes',
                    'One reminder 24 hours later to a reviewer who has not answered, and nothing more',
                )),
                array('kind' => 'decision', 'who' => 'Reviewer', 'title' => 'Answered within 5 days?', 'escalate' => $this->_screenEsc(
                    'The proposal expires',
                    'Add the course to the queue on Marketing → Email Marketing again, or click Run Now.',
                    'No email: the flyer\'s card shows Expired')),
                array('kind' => 'decision', 'who' => 'Reviewer', 'title' => 'Approved?', 'next' => 'Approve', 'side' => array(
                    'label' => 'Request changes',
                    'title' => 'Flyer drawn again and re-sent',
                    'lines' => array(
                        'The reviewer writes what to change',
                        'The same course is drawn again with fresh course data and the feedback, QA-checked and emailed for approval',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Book the send day', 'lines' => array(
                    'One approval is enough: the flyer is booked in ' . $sender . ' for the next free ' . $days . ' at 08:00',
                    'The fee is checked against the course page first; a changed fee redraws the flyer',
                    'The flyer is posted once to LinkedIn and the Facebook page',
                    'The next course in the queue is proposed at once when the week has room',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Booked?', 'escalate' => $this->_screenEsc(
                    'The booking failed',
                    'Click Approve again (in the email or on Marketing → Email Marketing). The reason is on the screen, for example the week\'s send days are full.',
                    'The reviewer sees the reason on the approval page')),
                array('kind' => 'timer', 'who' => $sender, 'title' => 'Send day at 08:00', 'opens' => 'reach-subscriber', 'lines' => array(
                    $sender . ' sends the newsletter to the ' . $site . ' subscriber list',
                    'The Reach Subscriber workflow keeps that list filled',
                    'Every newsletter has an unsubscribe link',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Sent', 'lines' => array(
                    'The flyer\'s card shows Blasted on Marketing → Email Marketing',
                    'Opens and clicks on the Marketing Dashboard',
                    'Every day, addresses that hard-bounced are unsubscribed, so no later newsletter goes to them',
                )),
            ),
            'Newsletter Agentic Workflow'
        );
        $guide['flow']['updated'] = '25 Dec 2026';
        return $guide;
    }

    /**
     * Marketing → Blog (user request 2026-12-22), every site: the agentic blog writer. A course is picked,
     * a research agent and a writer agent make the post, a reviewer approves it (or it publishes at once
     * where review is off), it goes live on the Tuesday or Friday slot and is shared to LinkedIn and
     * Facebook. Code: Blog/Model/Cron/Autoblog.php (run, sendForReview, scheduleApproved,
     * regenerateOnChanges, publishDue, shareEverywhere), Blog/controllers/IndexController.php (decide).
     */
    protected function _blogGuide()
    {
        $g       = Mage::helper('mmd_marketing/blastguard');
        $site    = $this->_siteName();
        $review  = !Mage::getStoreConfigFlag('mmd_blog/autoblog/auto_publish');
        $nodes = array(
            array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 09:00', 'lines' => $review
                ? array(
                    'A post is written only when one of the next Tuesday and Friday 09:00 slots is free: two posts a week',
                    'Never two posts awaiting approval at once',
                    'Staff can also start one at once with Generate Now or Run Now on Marketing → Blog & SMM',
                )
                : array(
                    'At most one post every 5 days',
                    'Staff can also start one at once with Generate Now or Run Now on Marketing → Blog & SMM',
                )),
            array('kind' => 'process', 'who' => 'This system', 'title' => 'Pick the course', 'lines' => array(
                'First the course at the top of the queue on Marketing → Blog & SMM, with its brief (topics, links)',
                'Else the best-selling course of the last 180 days that has no post yet' . ($g->isPartnerSite() ? '' : ' (WSQ courses only)'),
            )),
            array('kind' => 'process', 'who' => 'AI', 'title' => 'Research the topic', 'lines' => array(
                'A research agent searches the web for the latest on the course\'s subject: AI agents, agentic AI, n8n, new models, AI security and more',
                'It returns the angle, the key points and the sources',
                'Without web search the post is written as an evergreen guide',
            )),
            array('kind' => 'process', 'who' => 'AI', 'title' => 'Write the post', 'lines' => array(
                '1,200 to 1,800 words, citing at least two of the sources',
                'SEO title, description, keywords and tags',
                'Ends with the course to register for: every post is a lead magnet',
                'A hero image is made from the title',
            )),
        );
        if ($review) {
            $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => '✉ Approval email to the reviewers', 'lines' => array(
                $this->_toLine($g->reviewers(), 'No reviewer is set on this site, so no post can be approved by email'),
                'The email shows the whole post with Approve & schedule and Request changes',
                'One reminder 24 hours later, and nothing more',
            ));
            $nodes[] = array('kind' => 'decision', 'who' => 'Reviewer', 'title' => 'Answered within 5 days?', 'escalate' => $this->_screenEsc(
                'The post goes back to Draft',
                'Open Marketing → Blog & SMM, read the draft and approve it there, or delete it. Its slot is free again for the next post.',
                'No email: the post shows as Draft'));
            $nodes[] = array('kind' => 'decision', 'who' => 'Reviewer', 'title' => 'Approved?', 'next' => 'Approve', 'side' => array(
                'label' => 'Request changes',
                'title' => 'Post rewritten and re-sent',
                'lines' => array(
                    'The reviewer writes what to change',
                    'The AI rewrites the post with the feedback, makes a new hero image and emails it for approval again',
                ),
            ));
            $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Book the publish slot', 'lines' => array(
                'One approval books the next free Tuesday or Friday at 09:00, ' . $site . ' time',
            ));
            $nodes[] = array('kind' => 'timer', 'who' => 'This system', 'title' => 'Tuesday or Friday at 09:00', 'lines' => array(
                'The post is published on the blog when its slot comes (checked every 10 minutes)',
            ));
        } else {
            $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Published at once', 'lines' => array(
                'Approval is off on this site: the post goes live on the blog as soon as it is written',
            ));
        }
        $nodes[] = array('kind' => 'process', 'who' => 'This system', 'title' => 'Share on social media', 'lines' => array(
            'Posted once to LinkedIn and the Facebook page, with the post\'s link and the course to register for',
            'A share that fails is shown in the Execution tab; the post stays published',
        ));
        $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Live on the blog', 'lines' => array(
            'The homepage shows the latest four posts',
            'Readers can like the post and register for its course',
        ));

        $guide = $this->_guide('blog', 'Blog',
            $review
                ? 'Two lead-magnet blog posts a week: an AI research agent and writer make each post, a reviewer approves it, it goes live on Tuesday or Friday and is shared.'
                : 'A lead-magnet blog post at most every 5 days: an AI research agent and writer make each post, it goes live at once and is shared.',
            'Automatic flow',
            $review
                ? 'Course picked (queue first) → AI researches and writes the post → approval email to the reviewers → approved? Changes: rewritten and re-sent. Approved: booked for the next Tuesday or Friday 09:00 → published → shared to LinkedIn and Facebook.'
                : 'Course picked (queue first) → AI researches and writes the post → published at once → shared to LinkedIn and Facebook.',
            'This workflow sends no alert to staff: the reviewers get the approval email and one reminder. An expired post shows as Draft on Marketing → Blog & SMM; a failed share is in the Execution tab.',
            $nodes,
            'Blog Agentic Workflow'
        );
        $guide['flow']['updated'] = '22 Dec 2026';
        return $guide;
    }

    /**
     * Marketing → Testimonials (user request 2026-12-29), every site. Code:
     * Reviews/Model/Testimonials.php (hourly job); change both together.
     */
    protected function _testimonialsGuide()
    {
        $m = 'MMD_Reviews_Model_Testimonials';
        $chars = $m::MIN_CHARS;
        $guide = $this->_guide('testimonials', 'Testimonials',
            'Every hour: a 5-star learner review with a meaningful comment of several lines is added to the testimonials on the website.',
            'Automatic flow',
            'Learner review published → every hour: ' . $m::MIN_STAR . ' stars? → comment of several lines? → AI reads it: real praise and no complaint? → on the homepage and the Testimonials page, in the learner\'s own words.',
            'This workflow has no escalation and sends no email. When Claude does not answer, OpenAI reads the comment. A comment neither could read shows as Failed in the Execution tab and is tried again every hour for ' . $m::DAYS_BACK . ' days; the other reviews are still checked.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'A learner review is on the website', 'lines' => array(
                    'WSQ classes: the course feedback given on the LMS, sent here the moment it is submitted' . (Mage::helper('mmd_workflowguides/status')->isSg() ? ' (Training → LMS Course Reviews)' : ''),
                    'Non-WSQ classes: the class feedback, published by the Class Evaluation Subflow',
                    'A review written on the course page, once staff approve it',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every hour', 'lines' => array(
                    'Checks the new reviews that have a comment, each one once',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => $m::MIN_STAR . ' stars?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Stays on the course page only',
                    'lines' => array('Every rating must be ' . $m::MIN_STAR . ' stars: the course, the trainer and the training environment'),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Meaningful comment of several lines?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Stays on the course page only',
                    'lines' => array(
                        'More than ' . ($m::MIN_WORDS - 1) . ' words, at least ' . $m::MIN_SENTENCES . ' sentences and ' . $chars . ' characters',
                        'No link, email address, phone number or NRIC in it',
                        'Not the same words as a testimonial of the course, and the course is still on the website',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'AI', 'title' => 'AI reads it: real praise?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Stays on the course page only',
                    'lines' => array(
                        'A complaint, a suggestion or a request, however polite',
                        'General praise that tells a future learner nothing',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Added to the testimonials', 'lines' => array(
                    'The learner\'s words, name, ratings and date are not changed',
                    'The heading is a short phrase from the learner\'s own words',
                )),
                array('kind' => 'end', 'who' => 'Visitor', 'title' => 'On the homepage and the Testimonials page', 'lines' => array(
                    'The newest testimonial is always first on the homepage; the other three change on every visit',
                    'Staff can take one off in Course Reviews → Featured Reviews: it is never added again',
                    'Staff can add one too, only with ' . $m::MIN_STAR . ' stars and more than ' . ($m::MIN_WORDS - 1) . ' words',
                )),
            ),
            'Testimonials Agentic Workflow'
        );
        $guide['flow']['updated'] = '2 Jan 2027';
        return $guide;
    }

    /**
     * Marketing → Lead Capture (user request 2026-12-22), every site: an enquiry form is saved, emailed to
     * staff and acknowledged; its email joins the Reach list; for Contact Us, Corporate, Customised and
     * Franchise leads an AI drafts a personal reply that a reviewer approves before it is sent.
     * Code: MagentoCaptcha/controllers/IndexController.php (Contact Us), the Corporate / Customised /
     * Franchise / Coursedev / Wpl / Sctp form controllers, LeadMail/Helper/Data.php (notify),
     * Leads/Helper/Data.php (sendAutoReply), Leads/Model/Cron/Draftreview.php, Leads/controllers/ReviewController.php.
     */
    protected function _leadCaptureGuide()
    {
        $leads     = Mage::helper('mmd_leads');
        $reviewers = $leads->getDraftReviewers();
        $to        = trim((string) Mage::getStoreConfig('mmd_leadmail/notify/to_email'));
        $cc        = array_values(array_filter(array_map('trim', explode(',', (string) Mage::getStoreConfig('mmd_leadmail/notify/cc')))));
        $replyCc   = array_values(array_filter(array_map('trim', preg_split('/[,;]+/', (string) Mage::getStoreConfig('mmd_leads/auto_reply/cc')))));
        $draftsOn  = Mage::getStoreConfigFlag('mmd_leads/draft_review/enabled') && $reviewers
            && (Mage::helper('mmd_workflowguides/status')->isSg() || Mage::getStoreConfigFlag('mmd_leads/draft_review/allow_local_review_email'));
        $guide = $this->_guide('lead-capture', 'Lead Capture',
            'Every enquiry form: the lead is saved, emailed to staff and acknowledged, joins the newsletter list, and gets a personal reply drafted by AI and approved by a reviewer.',
            'Automatic flow',
            'Enquiry form → spam check → lead saved and emailed to staff → acknowledgement to the visitor → Reach Subscriber → AI drafts a personal reply → reviewer approves? Changes: redrafted. Approved: the reply is emailed to the lead.',
            'The staff email is the alert: every enquiry is emailed to the address below. Nothing else goes to staff; a reply that failed shows on the approval page and in the Execution tab.',
            array(
                array('kind' => 'start', 'who' => 'Visitor', 'title' => 'A visitor sends an enquiry form', 'lines' => array(
                    'Contact Us, including the UTAP and SFEC claim kit requests',
                    'Corporate Training, Customised Training, Franchise',
                    'Classroom Rental, Course Development, Workplace Learning, SCTP',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Passes the spam check?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Not saved',
                    'lines' => array(
                        'A hidden trap field and Cloudflare Turnstile stop bots',
                        'The visitor is asked to try again',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => '✉ Lead saved and emailed to staff', 'lines' => array(
                    'Saved on Marketing → Lead Generation: General Enquiry, Corporate Training, Customized Training, Franchise Enquiry',
                    ($to !== '' ? 'To ' . $to : 'To the store\'s lead mailbox') . ($cc ? '; Cc ' . implode(', ', $cc) : ''),
                    'UTAP and SFEC claim kit requests also go to the enquiry mailbox',
                )),
                array('kind' => 'process', 'who' => 'Visitor', 'title' => '✉ Acknowledgement to the visitor', 'lines' => array(
                    'Contact Us: an automatic reply with the details of the matching courses (' . (Mage::getStoreConfigFlag('mmd_leads/auto_reply/enabled') ? 'on' : 'off') . ' on this site)',
                    'Other forms: the thank-you message on the page',
                )),
                array('kind' => 'subflow', 'who' => 'This system', 'title' => 'Reach Subscriber', 'opens' => 'reach-subscriber', 'lines' => array(
                    'The email joins the ' . $this->_siteName() . ' newsletter list on Hostinger Reach',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Contact Us, Corporate, Customised or Franchise lead?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Staff reply by hand',
                    'lines' => array(
                        'Classroom Rental, Course Development, Workplace Learning and SCTP enquiries: staff answer from the staff email',
                    ),
                )),
                array('kind' => 'timer', 'who' => 'AI', 'title' => 'Every 5 minutes: AI drafts a personal reply', 'lines' => array(
                    'New leads of the last 2 days with no reply yet, three of each kind at a time',
                    'Written from the enquiry and the matching courses',
                    'AI reply drafts are ' . ($draftsOn ? 'on' : 'off') . ' on this site' . ($draftsOn ? '' : ': staff reply to each lead by hand'),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => '✉ Draft emailed for approval', 'lines' => array(
                    $this->_toLine($reviewers, 'No reviewer is set on this site'),
                    'Review & approve opens a page showing exactly what goes to whom; nothing is sent before the reviewer confirms',
                    'The reply can also be edited and sent from the lead\'s page in the admin',
                )),
                array('kind' => 'decision', 'who' => 'Reviewer', 'title' => 'Approved?', 'next' => 'Approve', 'side' => array(
                    'label' => 'Request changes',
                    'title' => 'Reply redrafted and re-sent',
                    'lines' => array(
                        'The reviewer writes what to change',
                        'The AI redrafts the reply and emails it for approval again',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Reply sent?', 'escalate' => $this->_screenEsc(
                    'The reply could not be sent',
                    'Click the approve link again, or send the reply from the lead\'s page in the admin.',
                    'The reviewer sees the reason on the approval page')),
                array('kind' => 'end', 'who' => 'Visitor', 'title' => '✉ Personal reply emailed to the lead', 'lines' => array(
                    'In the branded course-reply email' . ($replyCc ? ', Cc ' . implode(', ', $replyCc) : ''),
                    'The lead is marked Replied',
                )),
            ),
            'Lead Capture Agentic Workflow'
        );
        $guide['flow']['updated'] = '22 Dec 2026';
        return $guide;
    }

    /**
     * Admin → Website Course Registration Agentic Flow (user request 2026-12-18): a short flow that
     * hands each order to its subflow. Singapore: WSQ (TGS-) course? Yes → WSQ Registration Subflow,
     * No → Non-WSQ Registration Subflow. Malaysia and Ghana sell non-WSQ courses only, so every
     * order follows the Non-WSQ Registration Subflow.
     */
    protected function _registrationGuide()
    {
        $isSg  = Mage::helper('mmd_workflowguides/status')->isSg();
        $nodes = array(
            array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner registers on the website', 'lines' => array(
                'The learner picks the course date and time and completes checkout',
                'The order is the registration; the learner gets the website\'s order confirmation email (copy list: Email alerts, below the chart)',
            )),
        );
        $nonWsqLines = array(
            'The class is created and the learner added',
            'The class is on the ' . ($this->_lmsCalendar() ? 'LMS Admin Calendar' : 'Admin Calendar') . ' as Pending, with a Google event for every class day (Google emails nobody)',
            'Trainer Assignment Subflow: a trainer is invited within a minute or two (Automated Invitations on)',
            'Once a trainer accepts (or staff assign one): the class is Confirmed, one Google Meet link is made and saved to the class, and the trainer is its co-host',
            'Then Pre Class Info',
        );
        if ($isSg) {
            $nodes[] = array('kind' => 'decision', 'who' => 'This system', 'title' => 'WSQ course (TGS- code)?', 'next' => 'Yes', 'side' => array(
                'label' => 'No',
                'title' => 'Non-WSQ Registration Subflow',
                'lines' => $nonWsqLines,
                'opens' => 'nonwsq-registration',
            ));
            $nodes[] = array('kind' => 'subflow', 'who' => 'LMS', 'title' => 'WSQ Registration Subflow', 'opens' => 'wsq-registration', 'lines' => array(
                'The order goes to the LMS the moment it is placed',
                'The LMS enrols the learner on TPGateway and on its Admin Calendar, then reports back',
            ));
            $nodes[] = array('kind' => 'end', 'who' => 'This system', 'title' => 'Order status: Enrolled', 'lines' => array(
                'WSQ, CASL and IBF classes are run from the LMS',
            ));
            $flowSummary = 'Website order → WSQ (TGS-) course? Yes: WSQ Registration Subflow (the LMS enrols the learner; order status Enrolled). No: Non-WSQ Registration Subflow (class, trainer, Google Calendar and Meet, Pre Class Info).';
        } else {
            $nodes[] = array('kind' => 'subflow', 'who' => 'This system', 'title' => 'Non-WSQ Registration Subflow', 'opens' => 'nonwsq-registration', 'lines' => $nonWsqLines);
            $nodes[] = array('kind' => 'end', 'who' => 'Learner', 'title' => 'Learner ready for the class', 'lines' => array(
                'Every course on this site is non-WSQ: each order follows the Non-WSQ Registration Subflow',
            ));
            $flowSummary = 'Website order → Non-WSQ Registration Subflow: class created and learner added → trainer invited → class Confirmed → Google Calendar and Meet → Pre Class Info.';
        }

        $guide = $this->_guide('registration', 'Web Registration',
            $isSg
                ? 'After a learner registers on the website: WSQ orders follow the WSQ Registration Subflow, non-WSQ orders the Non-WSQ Registration Subflow.'
                : 'After a learner registers on the website: every order follows the Non-WSQ Registration Subflow.',
            'Automatic flow',
            $flowSummary,
            'The escalation points are in the subflows.',
            $nodes,
            'Website Course Registration Agentic Flow');
        $guide['flow']['recipients_form'] = array('order_copy');
        return $guide;
    }

    /**
     * Admin → WSQ Registration Subflow (Singapore only): a TGS- order goes to ai-lms-tms, which enrols
     * the learner and reports back; the order status becomes Enrolled (user rules 2026-12-17).
     * Code: Courses/Model/LmsOrderPush.php, Courses/Model/TmsOrderEnrolled.php.
     */
    protected function _wsqRegistrationGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $on     = $status->lmsTriggerOn();
        $guide  = $this->_guide('wsq-registration', 'WSQ Registration',
            'A WSQ, CASL or IBF (TGS-) order: sent to the LMS at once, enrolled there, and marked Enrolled here.',
            'Automatic flow',
            'WSQ (TGS-) order → sent to the LMS at once → LMS has the order? (escalation email when not) → the LMS enrols the learner → enrolled in the LMS? Yes: order status Enrolled; No: it stays Pending or Processing.',
            'The escalation is an email to the lists below, from the live site only.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'A WSQ (TGS-) course is ordered', 'lines' => array(
                    'From Web Registration: WSQ, CASL and IBF courses',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Send the order to the LMS', 'lines' => $on
                    ? array(
                        'The moment the order is placed (or cancelled), with all its details: learner, course, class dates, sponsorship and company',
                        'Sent from a background process, so the learner\'s checkout page never waits for the LMS',
                        'No schedule: each new order also brings in any order an earlier send missed',
                    )
                    : array(
                        'Off on this site: funded orders are not sent to the LMS',
                    )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'LMS has the order?', 'escalate' => $this->_emailEsc(
                    'The order did not reach the LMS',
                    'Open the order in the LMS (Order Enrolment); if it is not there, ask the IT team to resend it.',
                    $status->addresses(MMD_WorkflowGuides_Helper_Status::LMS_ALERT_TO_PATH),
                    $status->addresses(MMD_WorkflowGuides_Helper_Status::LMS_ALERT_CC_PATH)
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'The LMS enrols the learner', 'lines' => array(
                    'Enrolled on TPGateway and added to the class on the LMS Admin Calendar',
                    'Its steps and emails are in the LMS: Agentic Workflows → Website Course Registration',
                )),
                array('kind' => 'decision', 'who' => 'LMS', 'title' => 'Enrolled in the LMS?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'The order stays Pending or Processing',
                    'lines' => array(
                        'Nothing changes on this website until the LMS reports the enrolment',
                        'An order the LMS cannot enrol waits at Needs attention in the LMS, and the LMS emails staff',
                    ),
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Order status: Enrolled', 'lines' => array(
                    'The LMS tells this system that the learner is enrolled',
                    'Once every WSQ course on the order is enrolled, the status becomes Enrolled, with a note in the order history; the learner is not emailed',
                    'A completed, cancelled or held order is never changed',
                )),
            ),
            'WSQ Registration Subflow'
        );
        $guide['flow']['recipients_form'] = array('lms_alert_to', 'lms_alert_cc');
        return $guide;
    }

    /**
     * Admin → Non-WSQ Registration Subflow (every site; as ai-lms-tms, user request 2026-12-18):
     * class created and learner added → one Google Calendar event per class day (not recurring), while
     * Pending (user request 2026-12-21) → Trainer Assignment Subflow → once a trainer accepts, the
     * class is Confirmed → one Meet link for all the days whatever the class type, saved as the class's
     * Virtual Class Link → trainer as guest and Meet co-host → Pre Class Info. Code: RoleManager/Model/Cron/ClassFormation.php,
     * CourseRunEnrolmentService.php, TrainerInvitationTrigger.php, Cron/GoogleCalendarSync.php,
     * WorkflowGuides/Model/FlowAlert.php. Singapore (user request 2026-12-28): the class goes to the LMS
     * Admin Calendar first and the LMS writes Google Calendar (RoleManager/Model/LmsClassCalendar.php).
     */
    protected function _nonWsqRegistrationGuide()
    {
        $lms     = $this->_lmsCalendar();
        $status  = Mage::helper('mmd_workflowguides/status');
        $stopped = $this->_emailEsc(
            'The Registration workflow stopped',
            'The class job failed, or has not finished a run in 15 minutes: check that the scheduler (cron) runs on this server, then read the job\'s message in Cron Jobs.',
            $status->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_TO_PATH),
            $status->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_CC_PATH)
        );
        $cfOn  = Mage::getStoreConfig('mmd/class_formation/enabled');
        $classFormationOff = $cfOn !== null && $cfOn !== '' && !(int) $cfOn;
        $days  = max(1, min(365, (int) (Mage::getStoreConfig('mmd/trainer_invitation/window_days') ?: 30)));
        $guide = $this->_guide('nonwsq-registration', 'Non-WSQ Registration',
            'A non-WSQ (C code) order: the class is created on the ' . ($lms ? 'LMS Admin Calendar' : 'Admin Calendar') . ' and Google Calendar and the learner added, a trainer is invited, and once the trainer accepts, the class is Confirmed and gets its Google Meet link.',
            'Automatic flow',
            'Non-WSQ order → class created at checkout (the every-minute job picks up any order missed) → learner added → ' . ($lms ? 'class on the LMS Admin Calendar → the LMS writes a' : 'a') . ' Google event for every class day (class still Pending, Google emails nobody) → Trainer Assignment Subflow → trainer confirmed? → class Confirmed on the ' . ($lms ? 'LMS Admin Calendar' : 'Admin Calendar') . ' → one Google Meet link, saved to the class page → trainer a guest and Meet co-host → Pre Class Info.',
            'Each escalation is an email to the lists below. The "workflow stopped" alert is checked every hour and sent once a day for the same cause, from the live site only.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'A non-WSQ (C code) course is ordered', 'lines' => array(
                    'From Web Registration; staff can also add a learner or create a class by hand (Class Management)',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Create the class', 'lines' => array_values(array_filter(array(
                    'At checkout the order joins its class; every minute the Class Formation job picks up any order missed (orders in Processing or Complete)',
                    'The same course, dates and times join one class; a new class gets its Class ID (e.g. C000042) and shows on the Admin Calendar as Pending',
                    $classFormationOff ? 'Switched OFF on this site: orders do not form classes' : '',
                )))),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Class Formation job running?', 'escalate' => $stopped),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Add the learner to the class', 'lines' => array(
                    'The learner\'s name and email go on the class roster; the same learner is never added twice',
                )),
                array('kind' => 'process', 'who' => $lms ? 'LMS' : 'Google', 'title' => $lms ? 'LMS Admin Calendar, then Google Calendar (class still Pending)' : 'Google Calendar events (class still Pending)', 'lines' => array_values(array_filter(array(
                    $lms ? 'Within a minute of the registration the class goes to the LMS and shows on its Admin Calendar; the LMS then writes Google Calendar' : '',
                    ($lms ? 'Before' : 'Within a minute of the registration, before') . ' any trainer accepts: one event for every class day, not a recurring series (a 3-day class has 3 events)',
                    'Same layout as the LMS\'s WSQ events on the same calendar ("Day 1 - [VIRTUAL] Course title", colour, course code, class ID, LMS link); no Meet link yet',
                    'Every registered learner is added as a guest; Google sends nobody an email',
                    $lms ? 'Staff change the dates, times, class type or venue, remove a learner or delete the class on the LMS Admin Calendar only; the class here follows at once' : '',
                    $lms ? 'The LMS does not answer: the class is sent again for about three days, and the class page says so' : '',
                )))),
                array('kind' => 'subflow', 'who' => 'Trainer', 'title' => 'Trainer Assignment Subflow', 'opens' => 'trainer-assignment-subflow', 'lines' => array(
                    'Started within a minute or two by the learner joining a class with no trainer (event trigger), when Automated Invitations is on',
                    'The course\'s approved trainers are invited one at a time, in rank order, until one accepts',
                )),
                array('kind' => 'decision', 'who' => 'Trainer', 'title' => 'Trainer confirmed?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'The class stays Pending',
                    'lines' => array(
                        'Its Google Calendar events stay without a Meet link',
                        'Every Monday 10:00 the schedule trigger runs the subflow again for a class starting in the next ' . $days . ' days still without a trainer',
                        'A class nobody is registered for is Cancelled on its start date',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => $lms ? 'Class Confirmed on the LMS Admin Calendar' : 'Class Confirmed on the Admin Calendar', 'lines' => array(
                    'A learner and a trainer (one who accepted, or one staff assigned): the class shows as Confirmed with its class info (course, dates and times, venue, trainer, learners)',
                    'Also on the trainer\'s Trainer Calendar',
                )),
                array('kind' => 'process', 'who' => 'Google', 'title' => 'Google Meet link created', 'lines' => array(
                    'One link for every day, whatever the class type (classroom too): the class\'s own Virtual Class Link, else the course\'s Meet link, else a new Google Meet link',
                    'Saved to the class page as its Virtual Class Link and put on every day\'s event',
                    'A Virtual or Hybrid class\'s Meet records automatically, as in the LMS (needs the same Google Meet permission as the co-host)',
                )),
                array('kind' => 'process', 'who' => 'Google', 'title' => 'Trainer added and made Meet co-host', 'lines' => array(
                    'The trainer is a guest on every day\'s event',
                    'Meet co-host needs the Google Meet permission; until it is given the trainer is a guest only',
                    'A learner added or a trainer who accepts is added to the events within a minute; ' . ($lms ? 'new dates are written when staff save them on the LMS Admin Calendar' : 'new dates are written when a trainer accepts, an agent edits the class, or staff click Sync to Google Calendar on the class page'),
                    'A learner removed from the class and a trainer who is replaced are taken off the events; a guest staff added by hand stays',
                )),
                array('kind' => 'end', 'who' => 'Learner', 'title' => 'Next: Pre Class Info Subflow', 'opens' => 'pre-class-info', 'lines' => array(
                    'Final Class Confirmation 7 days before and Welcome to LMS 3 days before (daily 10:00); a class confirmed later gets them within a minute',
                )),
            ),
            'Non-WSQ Registration Subflow'
        );
        $guide['flow']['updated'] = $lms ? '29 Dec 2026' : '21 Dec 2026';
        $guide['flow']['recipients_form'] = array('alert_to', 'alert_cc');
        return $guide;
    }

    /** Non-WSQ classes go to the LMS Admin Calendar first and the LMS writes Google Calendar (Singapore)? */
    protected function _lmsCalendar()
    {
        return Mage::getSingleton('mmd_rolemanager/lmsClassCalendar')->isEnabled();
    }

    /**
     * Training → Pre Class Info Subflow (non-WSQ classes, as ai-lms-tms Pre Class Info): the two
     * learner emails before a Confirmed class. Code: RoleManager/Model/ClassLearnerMail.php
     * (job mmd_rolemanager_class_learner_mail, daily 10:00 store time).
     */
    protected function _preClassGuide()
    {
        $mail = Mage::getModel('mmd_rolemanager/classLearnerMail');
        $on   = $mail->isEnabled();
        $site = $mail->site();
        $app  = $site && $site['app'] ? $site['app'] : null;
        $stores = $app ? array_keys(array_filter(array('App Store' => $app['ios'], 'Google Play' => $app['android']))) : array();
        $login = $site ? preg_replace('#^https?://#', '', $site['url']) . '/learnerlogin' : '<site>/learnerlogin';
        $checklist = 'Trainer: the same email in one of their own, with a Trainer checklist: take attendance every session (E-Attendance, Take Attendance QR) and run the class survey before the class ends (Course Feedback QR)';
        $guide = $this->_guide('pre-class-info', 'Pre Class Info',
            'The emails before a Confirmed non-WSQ class: Final Class Confirmation 7 days ahead and Welcome to LMS 3 days ahead.',
            'Automatic flow',
            'Every day at 10:00 → class Confirmed (learner and trainer)? → 7 days before: Final Class Confirmation → 3 days before: Welcome to LMS → late catch-up within a minute, and an hourly check (07:30 to 21:30) that every Confirmed class has sent Welcome to LMS to its learners and trainer; latest 09:00 on class day → Delivery Subflow.',
            'This subflow has no escalation: a class Confirmed late gets its emails within a minute, or at the next hourly check (07:30 to 21:30), until 09:00 on the class day.',
            array(
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 10:00', 'lines' => array(
                    'Non-WSQ (C code) classes starting in the next ' . MMD_RoleManager_Model_ClassLearnerMail::FINAL_DAYS . ' days (job Class Learner Emails, store time)',
                    $on ? 'WSQ, CASL and IBF (TGS-) classes get theirs from the LMS' : 'Switched OFF on this site: no email is sent',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Class Confirmed? (learner and trainer)', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'No email yet: the class is not Confirmed',
                    'lines' => array(
                        'Learners but no trainer: Trainer Assignment invites one',
                        'No learners: the class is Cancelled on its start date',
                        'Once Confirmed it gets its emails within a minute, or at the next hourly check (07:30 to 21:30); latest 09:00 on the class day',
                    ),
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ ' . MMD_RoleManager_Model_ClassLearnerMail::FINAL_DAYS . ' days before: Final Class Confirmation', 'lines' => array(
                    'One email per class from the site\'s Gmail: To the site\'s class-mail address, Cc the template\'s CC list, every learner in Bcc',
                    $checklist,
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => '✉ ' . MMD_RoleManager_Model_ClassLearnerMail::WELCOME_DAYS . ' days before: Welcome to LMS', 'lines' => array(
                    'Sign in at ' . $login . ' with a one-time password (OTP) and download the course materials (each site links to its own domain: .com.sg, .com.my, .com.gh)',
                    $stores ? 'App download: ' . $app['name'] . ' on ' . implode(' and ', $stores) . ' (SG, MY and GH each have their own app)' : 'No learner app on this site yet',
                    'Same To, Cc and Bcc; ' . lcfirst($checklist),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Late catch-up, within a minute', 'lines' => array(
                    'A trainer who accepts or is assigned at the last minute, or a learner added late: the class is marked and, within a minute, the learners and the trainer get the emails they have not had yet (Welcome to LMS, and Final Class Confirmation if missed)',
                    'Works up to the morning of the class: the latest is 09:00 on the first day of the class',
                    'Safety net: every hour from 07:30 to 21:30 the system checks every Confirmed class starting within 3 days (2 days at 07:30 to 09:30, so the 10:00 run sends first) and sends Welcome to LMS (and a missed Final Class Confirmation) to any learner or trainer who has not had it',
                    'Each person gets each email once per class start date; a late learner gets it in a new email Bcc\'d to them only',
                )),
                array('kind' => 'end', 'who' => 'Learner', 'title' => 'Learners ready for the class', 'lines' => array(
                    'Next: Delivery Subflow',
                )),
            ),
            'Pre Class Info Subflow'
        );
        return $guide;
    }

    /**
     * Training → Delivery Subflow (non-WSQ classes; the learner emails before the class are the
     * Pre Class Info Subflow, attendance is merged in here, 2026-12-18): QR check-in and
     * E-Attendance, the Lesson with its quizzes, practice exam, feedback; the 18:30 email and
     * reviews are the Class Evaluation Subflow. Code: Attendance (IndexController /checkin,
     * Helper::publicCheckIn), LessonQuiz, PracticeExam, FeedbackForm.
     */
    protected function _deliveryGuide()
    {
        $cc   = Mage::getModel('mmd_feedbackform/cron_digest')->siteCc();
        return $this->_guide('lesson-delivery', 'Delivery Subflow',
            'Running a non-WSQ class: Google Meet, Take Attendance (QR check-in and E-Attendance), the Lesson and its quizzes, practice exam and feedback.',
            'Class steps',
            'From Pre Class Info → class page: Meet link, attendance QR, WhatsApp group → Take Attendance: learners check in by QR, the trainer completes E-Attendance → teach from the Lesson, quizzes by QR → quiz results and practice exam → feedback → Class Evaluation Subflow: evening email to the trainer (18:30, or 22:30 after an evening class), reviews on the course page.',
            'Every escalation of this workflow is a message on screen. No email is sent to staff.',
            array(
                array('kind' => 'start', 'who' => 'Trainer', 'title' => 'Open the class page', 'lines' => array(
                    'From Pre Class Info: the learners have their emails; the class is under the trainer\'s My Classes',
                    'Google Meet link on every Confirmed class (physical, virtual and hybrid); the trainer is a guest on the class events',
                    'Take Attendance QR and the class WhatsApp group QR',
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => 'Take Attendance: learner checks in by QR', 'lines' => array(
                    'Name, email and signature; a walk-in joins the class roster at once',
                    'Marked present for the session the clock picks: AM 08:00 to 12:00, PM 12:00 to 18:00 (Malaysia evening classes and LMS timetables use their own session times)',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Check-in open?', 'escalate' => $this->_screenEsc(
                    'The check-in link is not valid, or check-in is not open now',
                    'Show the QR again from the class page. Outside the class days and hours, mark the learner in E-Attendance.',
                    'Shown to the learner on the check-in page')),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Take Attendance: E-Attendance', 'lines' => array(
                    'Tick Present, give a reason of absence, add a learner; a change to a finished class needs a reason',
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Teach from the Lesson', 'lines' => array(
                    'Topics, sub topics, links and videos of the course',
                    'Show QR on a quiz: learners take it on their phones, scored on the server',
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => 'Assessment: quiz results and practice exam', 'lines' => array(
                    'Quiz Results: every learner and every quiz; full-screen Leaderboard',
                    'Practice exam when the course has one (Singapore): checked-in learners are registered at once; if the exams site does not answer, they get the Self-Register form',
                )),
                array('kind' => 'process', 'who' => 'Learner', 'title' => 'Class feedback', 'lines' => array(
                    'From the class\'s feedback QR: the review is saved, unpublished, until the class ends',
                )),
                array('kind' => 'subflow', 'who' => 'Trainer', 'title' => 'Class Evaluation Subflow', 'opens' => 'class-evaluation-subflow', 'lines' => array(
                    'In the evening of the class\'s last day (18:30, or 22:30 after an evening class): the learners\' feedback is emailed to the trainer, Cc ' . ($cc ? implode(', ', $cc) : 'nobody (no list for this site)'),
                    'Those of ' . MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS . ' stars or more are then added to the course page as reviews',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Class delivered', 'lines' => array(
                    'Attendance counts towards the certificate (Certificate workflow); the review scores rank the trainer (Ranking Subflow)',
                )),
            ),
            'Delivery Subflow'
        );
    }

    /**
     * Training → Class Evaluation Subflow (non-WSQ classes, user request 2026-12-18): the class
     * feedback goes to the trainer in the evening of the class's last day, Cc the site's staff
     * (SG angch@ + tansc@), and is added to the course page as reviews. One job does both:
     * FeedbackForm/Model/Cron/Digest.php (mmd_feedbackform_digest, daily 18:30 site time, and
     * 22:30 for a class still running at 18:30).
     */
    protected function _classEvaluationGuide()
    {
        $digest = Mage::getModel('mmd_feedbackform/cron_digest');
        $cc     = $digest->siteCc();
        $ccText = $cc ? implode(', ', $cc) : 'nobody (no list for this site)';
        $min    = MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS;
        $guide  = $this->_guide('class-evaluation-subflow', 'Class Evaluation',
            'The learners\' class feedback: emailed to the trainer in the evening of the class\'s last day (18:30, or 22:30 after an evening class), Cc ' . $ccText . '; those of ' . $min . ' stars or more are added to the course page as reviews.',
            'Automatic flow',
            'Learners give feedback by the class QR → every day at 18:30 (22:30 for evening classes): classes that have ended → feedback given? → Class Evaluation email to the trainer, Cc ' . $ccText . ' → ' . $min . ' stars or more? → review added to the course page → the scores rank the trainer.',
            'This subflow has no escalation and emails no alert: a send that fails is shown in the Execution tab and tried again at the next run (18:30 or 22:30), for 7 days after the class.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learners give class feedback', 'lines' => array(
                    'From the class\'s feedback QR (Course Feedback) or the learner app: 1 to 5 star ratings and comments',
                    'Saved unpublished: nothing shows on the course page while the class is running',
                )),
                array('kind' => 'timer', 'who' => 'This system', 'title' => 'Every day at 18:30 and 22:30', 'lines' => array(
                    'Non-WSQ classes that have ended: their last day is today, or was in the last ' . MMD_FeedbackForm_Model_Cron_Digest::DAYS_BACK . ' days (site time)',
                    'A class still running at 18:30 (evening classes end 21:00 to 22:00) waits for the 22:30 run, so the learners\' feedback from the last session is in the email',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Learners gave feedback?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'No email and no review',
                    'lines' => array('The class is checked again each evening for ' . MMD_FeedbackForm_Model_Cron_Digest::DAYS_BACK . ' days, in case feedback comes in late'),
                )),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => '✉ Class Evaluation email to the trainer', 'lines' => array(
                    'To the class\'s trainer, Cc ' . $ccText . ' (no trainer email on file: to the Cc list)',
                    'Every response with its ratings and comments; learners are shown as Learner 1, 2, … so the trainer never sees who wrote what',
                    'Once per class; feedback that comes in after it is on the class page (View All Reviews)',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => $min . ' stars or more?', 'next' => 'Yes', 'side' => $this->_reviewHeldSide()),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Added to the website reviews', 'lines' => array(
                    'In the same run, the review is published on the course page, and the course\'s star rating is updated',
                    'Late feedback is published at the next run; reviews written on the course page itself still wait for staff approval',
                    'A 5-star review with a meaningful comment is then added to the testimonials too (Marketing → Testimonials)',
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Reviews on the course page', 'opens' => 'trainer-ranking-subflow', 'lines' => array(
                    'The review scores rank the trainer for the next invitations (Ranking Subflow), those not on the course page included',
                )),
            ),
            'Class Evaluation Subflow'
        );
        $guide['flow']['updated'] = '30 Dec 2026';
        return $guide;
    }

    /** The "No" branch of "3 stars or more?", shared by the two course review flows. */
    protected function _reviewHeldSide()
    {
        return array(
            'label' => 'No',
            'title' => 'Held for staff',
            'lines' => array(
                'The average of the learner\'s star ratings is under ' . MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS . ': not shown on the course page',
                'It waits as Pending in Course Reviews → All Reviews, where staff can approve or reject it',
            ),
        );
    }

    /**
     * Training → LMS Course Reviews (Singapore only, staff only; user request 2026-12-30): the LMS sends
     * each learner's course feedback of a WSQ class, and it becomes a review on the course page.
     * Code: lms_feedback_review_api.php; ai-lms-tms lib/feedback/postReview.ts, called by
     * pages/api/external/auto-send-class-evaluation.ts and pages/api/feedback-form/submit.ts.
     */
    protected function _lmsCourseReviewsGuide()
    {
        $min   = MMD_Reviews_Helper_Data::COURSE_PAGE_MIN_STARS;
        $guide = $this->_guide('lms-course-reviews', 'LMS Course Reviews',
            'WSQ classes: the course feedback learners give on the LMS is sent here, and a review of ' . $min . ' stars or more is added to the course page.',
            'Automatic flow',
            'Learner gives course feedback on the LMS → the LMS sends it here at once (and emails the trainer at 7:30 PM) → course found → ' . $min . ' stars or more? → review on the course page.',
            'This workflow sends no email here. A feedback this website could not take shows as Failed in the Execution tab; the LMS sends it again at its next evening run and alerts its admin.',
            array(
                array('kind' => 'start', 'who' => 'Learner', 'title' => 'Learner gives course feedback on the LMS', 'lines' => array(
                    'At the end of a WSQ class: 1 to 5 stars for the course, the trainer and the training environment, and a comment',
                )),
                array('kind' => 'process', 'who' => 'LMS', 'title' => 'The LMS sends the feedback here', 'lines' => array(
                    'The moment the learner submits it; one that did not get through goes again with the LMS\'s 7:30 PM run, which also emails the trainer the Class Evaluation',
                    'One review per learner per class; the same feedback is never added twice',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Course on this website?', 'escalate' => $this->_screenEsc(
                    'No course with that code',
                    'Check the course code on this website and in the LMS. The LMS sends the feedback again at its next evening run.',
                    'Shown as Failed in the Execution tab; the LMS alerts its admin')),
                array('kind' => 'decision', 'who' => 'This system', 'title' => $min . ' stars or more?', 'next' => 'Yes', 'side' => $this->_reviewHeldSide()),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Added to the course page', 'lines' => array(
                    'Published at once, and the course\'s star rating is updated',
                    'The learner\'s words and ratings are not changed; feedback with no comment is added with its stars',
                )),
                array('kind' => 'end', 'who' => 'Visitor', 'title' => 'Review on the course page', 'opens' => 'testimonials', 'lines' => array(
                    'A 5-star review with a meaningful comment is then added to the testimonials too',
                )),
            ),
            'LMS Course Reviews Agentic Workflow'
        );
        $guide['flow']['updated'] = '30 Dec 2026';
        return $guide;
    }

    /**
     * Training → Trainer Assignment Agentic Flow (non-WSQ classes, as ai-lms-tms, user rules
     * 2026-12-17; drawn like ai-lms-tms TrainerAssignmentFlowChart 'main', 2026-12-18).
     * Code: RoleManager/Model/TrainerInvitationTrigger.php (event),
     * Model/Cron/TrainerInvitation.php (Monday run, hourly remind and expiry, processDue),
     * Model/TrainerInvitationService.php, Helper/Data.php::classStatus, GoogleCalendarSync.php.
     */
    protected function _trainerAssignmentGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $on     = $status->autoInviteOn();
        $days   = max(1, min(365, (int) (Mage::getStoreConfig('mmd/trainer_invitation/window_days') ?: 30)));
        $off    = 'Automated Invitations is OFF on this site: no automatic invitation, reminder or expiry; staff start invitations with Send Invitation, and a decline still passes to the next approved trainer (switch: Class Management → All Classes)';
        // Drawn as on ai-lms-tms (user request 2026-12-18): two triggers side by side, one subflow
        // card, then what follows an accepted invitation. 'nodes' holds only that tail.
        $guide  = $this->_guide('trainer-invitation', 'Trainer Assignment',
            'How a non-WSQ class gets its trainer: an event trigger or a schedule trigger starts the Trainer Assignment Subflow; the class is Confirmed when a trainer accepts.',
            'Two triggers, one subflow',
            'Event trigger (a learner joins a class with no confirmed trainer) or schedule trigger (every Monday 10:00) → Trainer Assignment Subflow: the next ranked trainer is invited by email and WhatsApp until one accepts → class Confirmed → trainer set up on the class.',
            'The escalation is in the Trainer Assignment Subflow (E1). A declined or unanswered invitation is not an escalation: the next approved trainer is invited automatically.',
            array(
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Class Confirmed', 'lines' => array(
                    'Confirmed only with at least one learner and one confirmed trainer',
                    'Without either, the class stays Pending; a class nobody is registered for is Cancelled on its start date',
                )),
                array('kind' => 'process', 'who' => 'Google', 'title' => 'Trainer set up on the class', 'lines' => array(
                    'The trainer is saved on the class and shows on the Admin Calendar and the Trainer Calendar',
                    'Their account gets the Trainer role at once (an account is made when they have none), so the class shows in their LMS',
                    'Google, within a minute: an event for every class day with one Meet link (saved to the class page); the trainer is a guest (and Meet co-host once the Google Meet permission is delegated); Google sends nobody an email',
                )),
                array('kind' => 'end', 'who' => 'Trainer', 'title' => 'Trainer confirmed', 'opens' => 'pre-class-info', 'lines' => array(
                    'The trainer gets a thank-you email; next: Pre Class Info, then the trainer teaches the class (Delivery Subflow)',
                    'Confirmed at the last minute (inside 7 days, even the day before): within a minute the learners and the trainer get the class emails they missed (Welcome to LMS once the class is 3 days away or less); the latest is 09:00 on the class day',
                )),
            ),
            'Trainer Assignment Agentic Flow'
        );
        $guide['flow']['triggers'] = array(
            array('badge' => 'Event trigger', 'kind' => 'start', 'who' => 'This system', 'title' => 'A learner joins a class with no confirmed trainer', 'lines' => array(
                'A new class is formed from a website order: the trainer invitation goes out with its first learner, as a class with no learner gets no trainer',
                'A learner is added to an existing class with no confirmed trainer: Add Learner, a QR check-in walk-in, a practice exam self-registration',
                $on ? 'Invited within a minute or two: no waiting for Monday' : $off,
            )),
            array('badge' => 'Schedule trigger', 'kind' => 'timer', 'who' => 'Scheduler', 'title' => 'Every Monday, 10 AM', 'lines' => array(
                'Then checks the classes starting in the next ' . $days . ' days',
                $on ? 'Every class with learners and no confirmed trainer runs the subflow' : $off,
            )),
        );
        $guide['flow']['subflow'] = array(
            'guide'    => 'trainer-assignment-subflow',
            'title'    => 'Trainer Assignment Subflow',
            'badge'    => 'One trainer at a time',
            'subtitle' => 'Invite the course\'s next approved trainer until one accepts',
            'steps'    => array(
                'Ready to invite? (C course code, a learner, no trainer, no invitation out)',
                'Invite the next approved trainer in ranked order (email and WhatsApp)',
                'Declined: the next trainer at once',
                'No answer (Automated Invitations on): a reminder after 3 days; after 7 days the invitation expires and the next trainer is invited',
                'Accepted: Trainer role on their account, trainer on the class, the Admin Calendar and the Google Calendar events',
            ),
            'escalations' => $this->_escalationDecisions($this->_assignmentSubflowGuide()),
        );
        $guide['flow']['recipients_form'] = array('invite_cc', 'notrainer_to', 'notrainer_cc');
        return $guide;
    }

    /** The decision titles of a workflow's escalation points, in order (E1, E2, …). */
    protected function _escalationDecisions(array $guide)
    {
        $out = array();
        foreach ($guide['flow']['nodes'] as $node) {
            if (!empty($node['escalate']) || !empty($node['side']['escalate'])) {
                $out[] = $node['title'];
            }
        }
        return $out;
    }

    /** Training → Trainer Assignment Subflow. Code: Model/TrainerInvitationService.php. */
    protected function _assignmentSubflowGuide()
    {
        $status = Mage::helper('mmd_workflowguides/status');
        $noTrainer = $status->noTrainerAddresses();
        $cc     = $status->addresses(MMD_WorkflowGuides_Helper_Status::INVITE_CC_PATH);
        $guide  = $this->_guide('trainer-assignment-subflow', 'Assignment Subflow',
            'One class: invite the approved trainers one at a time, in rank order, until one accepts.',
            'Automatic flow',
            'Ready to invite? → next trainer of the ranked list → anyone left? → invitation by email and WhatsApp → answered within a week (reminder after 3 days, expiry after 7)? → accepted? → trainer assigned to the class.',
            'Each escalation is an email to the lists below, or a message on screen.',
            array(
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Ready to invite?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Nothing is sent',
                    'lines' => array(
                        'Only a non-WSQ (C code) class that has not ended, with learners and no trainer',
                        'Not when invitations are paused (Pause Invite), the LMS runs the class, or an invitation is already out',
                    ),
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Pick the next approved trainer', 'lines' => array(
                    'The course\'s approved trainers in rank order (Ranking Subflow), from the top: the default trainer gets the first invitation (a course still on the old trainer list: in list order)',
                    'Inviting assigns nobody: the class has no trainer (Pending) until a trainer accepts',
                    'Skipped: a trainer already invited for this class (an expired invitation counts), with no email, or teaching another class at the same time',
                )),
                array('kind' => 'decision', 'who' => 'This system', 'title' => 'Anyone left to invite?', 'escalate' => $this->_emailEsc(
                    'No trainer left to invite',
                    'Add trainers to the course (Edit Course → Approved Trainers) and click Send Invitation for the class, or assign a trainer by hand (Class Management → All Classes).',
                    $noTrainer[0], $noTrainer[1])),
                array('kind' => 'process', 'who' => 'Trainer', 'title' => '✉ Invitation by email and WhatsApp', 'lines' => array(
                    'Email to the trainer, Cc: ' . ($cc ? implode(', ', $cc) : 'nobody yet (form below)') . '; the trainer accepts or declines from the email',
                    'WhatsApp: a short message pointing to the email, queued for the WhatsApp agent to send to the phone on the trainer\'s account (no account or no valid phone: email only)',
                )),
                array('kind' => 'decision', 'who' => 'Trainer', 'title' => 'Answered within a week?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Reminder, then the next trainer',
                    'lines' => array(
                        '3 days after the invitation: one reminder by email and WhatsApp, if the class has not started',
                        '7 days after the invitation: it expires, the class still has no trainer, and the next trainer is invited (back to Pick the next approved trainer)',
                        'Reminders and expiry run only when Automated Invitations is on',
                    ),
                )),
                array('kind' => 'decision', 'who' => 'Trainer', 'title' => 'Accepted?', 'next' => 'Yes', 'side' => array(
                    'label' => 'No',
                    'title' => 'Declined: the next trainer is invited at once',
                    'lines' => array('Only while the class is still ready to invite: not when staff assigned a trainer meanwhile, invitations are paused, or the class has ended', 'The trainer gets a thank-you email (same Cc)'),
                )),
                array('kind' => 'end', 'who' => 'Trainer', 'title' => 'Trainer assigned to the class', 'lines' => array(
                    'Only an accepted invitation makes a trainer the class\'s trainer, the default trainer included',
                    'The class is Confirmed at once and the trainer is on the Admin Calendar; within a minute they are a guest on every Google Calendar class-day event (and Meet co-host once the Google Meet permission is delegated)',
                    'The trainer\'s account gets the Trainer role (made if they have none)',
                    'Late (inside 7 days, even the day before): learners and trainer get the missed class emails within a minute (Welcome to LMS once the class is 3 days away or less); latest 09:00 on the class day',
                    'Back to Trainer Assignment',
                )),
            ),
            'Trainer Assignment Subflow'
        );
        $guide['flow']['recipients_form'] = array('invite_cc', 'notrainer_to', 'notrainer_cc');
        return $guide;
    }

    /** Training → Trainer Ranking Subflow. Code: RoleManager/Helper/Trainer.php::rankedProductTrainerAccounts. */
    protected function _rankingSubflowGuide()
    {
        $max = MMD_RoleManager_Helper_Trainer::MAX_STARRED;
        return $this->_guide('trainer-ranking-subflow', 'Ranking Subflow',
            'The order in which a course\'s approved trainers are invited: default trainer, starred trainers, then ranked by review score and classes conducted.',
            'Automatic flow',
            'The course\'s approved trainers → classes conducted → average review score → automatic rank → the default trainer first → starred trainers next → ranked list.',
            'This subflow has no escalation and sends no email.',
            array(
                array('kind' => 'start', 'who' => 'Staff', 'title' => 'The course\'s approved trainers', 'lines' => array(
                    'Edit Course → Approved Trainers',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Count the classes conducted', 'lines' => array(
                    'This course\'s classes the trainer taught that have ended (or end today), with at least one learner marked present',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Average the review score', 'lines' => array(
                    'Every 1 to 5 star rating learners gave those classes (class feedback)',
                    'A trainer with no ratings yet ranks after the scored trainers',
                )),
                array('kind' => 'process', 'who' => 'This system', 'title' => 'Automatic rank', 'lines' => array(
                    'Higher average score first, then more classes conducted, then the course\'s list order',
                )),
                array('kind' => 'decision', 'who' => 'Staff', 'title' => 'The course\'s default trainer?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'Gets the first invitation',
                    'lines' => array('One default trainer per course (Approved Trainers → Default)', 'Invited, never assigned: the class has no trainer until they accept; no answer or a decline leaves it vacant and the next trainer is invited'),
                )),
                array('kind' => 'decision', 'who' => 'Staff', 'title' => 'Starred by the admin?', 'next' => 'No', 'side' => array(
                    'label' => 'Yes',
                    'title' => 'After the default trainer',
                    'lines' => array('Up to ' . $max . ' starred trainers (Approved Trainers → Star), ranked among themselves by the same rule'),
                )),
                array('kind' => 'end', 'who' => 'This system', 'title' => 'Ranked list', 'lines' => array(
                    'Default trainer → starred trainers → ranked trainers',
                    'Worked out each time an invitation goes out; shown as Invite order on Edit Course',
                )),
            ),
            'Trainer Ranking Subflow'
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
