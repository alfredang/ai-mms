<?php
/**
 * Agentic Workflows status and alerts: is a workflow Active, Inactive or Stopped, which emails it sends, and
 * who gets the "workflow stopped" alert. Read from the system itself (Magento's cron history,
 * the workflow switches, the saved recipient lists), so the Agentic Workflows page shows what really runs.
 * Same idea as ai-lms-tms lib/sop/sopFlowStatusRule.ts.
 *
 *   Stopped   a job of the workflow failed on its last run, or has not finished a run in
 *             the last STALE_MINUTES minutes.
 *   Inactive  the workflow has a switch and it is off.
 *   Active    otherwise. A workflow with no scheduled job runs when staff act: Active.
 */
class MMD_WorkflowGuides_Helper_Status extends Mage_Core_Helper_Abstract
{
    const STALE_MINUTES   = 15;
    const JOB_CLASS       = 'mmd_rolemanager_class_formation';
    const ALERT_TO_PATH   = 'mmd/sop_alert/to';
    const ALERT_CC_PATH   = 'mmd/sop_alert/cc';
    /** "Order did not reach the TMS" escalation (Courses/Model/LmsOrderPush.php). */
    const LMS_ALERT_TO_PATH = MMD_Courses_Model_LmsOrderPush::ALERT_TO_PATH;
    const LMS_ALERT_CC_PATH = MMD_Courses_Model_LmsOrderPush::ALERT_CC_PATH;
    const INVITE_CC_PATH  = 'mmd/trainer_invitation/cc';
    /** "No trainer left to invite" escalation: its own lists (user rule 2026-12-18; empty = the staff alert lists). */
    const NO_TRAINER_TO_PATH = 'mmd/trainer_invitation/alert_to';
    const NO_TRAINER_CC_PATH = 'mmd/trainer_invitation/alert_cc';
    const ALERT_TEMPLATE  = 'Agentic Workflow Stopped Alert';
    const ORDER_COPY_PATH = 'sales_email/order/copy_to';

    /** The email lists an Agentic Workflow page can edit: form field => config path. */
    public static function recipientFields()
    {
        return array(
            'order_copy'   => self::ORDER_COPY_PATH,
            'alert_to'     => self::ALERT_TO_PATH,
            'alert_cc'     => self::ALERT_CC_PATH,
            'lms_alert_to' => self::LMS_ALERT_TO_PATH,
            'lms_alert_cc' => self::LMS_ALERT_CC_PATH,
            'invite_cc'    => self::INVITE_CC_PATH,
            'notrainer_to' => self::NO_TRAINER_TO_PATH,
            'notrainer_cc' => self::NO_TRAINER_CC_PATH,
        );
    }

    public function recipientLabel($field)
    {
        switch ($field) {
            case 'order_copy':
                return $this->__('Order confirmation: copy list (%s)', Mage::getStoreConfig('sales_email/order/copy_method') === 'copy' ? $this->__('separate copy') : $this->__('Bcc'));
            case 'alert_to':     return $this->__('Staff alerts (workflow stopped): To');
            case 'alert_cc':     return $this->__('Staff alerts (workflow stopped): Cc');
            case 'notrainer_to': return $this->__('No trainer left to invite: To');
            case 'notrainer_cc': return $this->__('No trainer left to invite: Cc');
            case 'lms_alert_to': return $this->__('Order did not reach the LMS: To');
            case 'lms_alert_cc': return $this->__('Order did not reach the LMS: Cc');
            case 'invite_cc':    return $this->__('Trainer invitation: Cc');
        }
        return $field;
    }

    /**
     * To / Cc of the "no trainer left to invite" alert: its own lists, else the staff alert lists,
     * list by list (a Cc saved here without a To is still used, with the staff To).
     */
    public function noTrainerAddresses()
    {
        $to = $this->addresses(self::NO_TRAINER_TO_PATH);
        $cc = $this->addresses(self::NO_TRAINER_CC_PATH);
        return array(
            $to ?: $this->addresses(self::ALERT_TO_PATH),
            ($to || $cc) ? $cc : $this->addresses(self::ALERT_CC_PATH),
        );
    }

    public function isSg()
    {
        return Mage::helper('mmd_mobileapi')->countryCode() === 'SG';
    }

    /** Does this site send a funded order to the TMS the moment it is placed? (Singapore, switch on.) */
    public function lmsTriggerOn()
    {
        return $this->isSg() && Mage::getModel('courses/lmsOrderPush')->isOn();
    }

    public function autoInviteOn()
    {
        return Mage::getStoreConfigFlag('mmd/trainer_invitation/auto_enabled');
    }

    public function forGuide($guideId)
    {
        switch ($guideId) {
            case 'registration':
            case 'nonwsq-registration':
                return $this->registration();
            case 'wsq-registration':
                return $this->lmsTriggerOn()
                    ? $this->_make('active', 'ok', $this->__('Runs the moment a WSQ order is placed or cancelled. It has no scheduled job.'), null)
                    : $this->_make('inactive', 'off', $this->__('Sending WSQ orders to the LMS is off on this site.'), null);
            case 'trainer-invitation':
            case 'trainer-assignment-subflow':
                return $this->_scheduled(array(
                        'mmd_rolemanager_trainer_invitation'          => $this->__('Trainer invitations (Monday 10:00)'),
                        'mmd_rolemanager_trainer_invitation_reminder' => $this->__('Reminders after 3 days and expiry after 7 days (hourly)'),
                    ),
                    $this->autoInviteOn() ? '' : $this->__('Automated Invitations is off: no automatic invitation, reminder or expiry. Staff start the invitations with Send Invitation; a decline still passes to the next approved trainer (switch: Class Management → All Classes).'));
            case 'trainer-ranking-subflow':
                return $this->_make('active', 'ok', $this->__('Worked out each time an invitation goes out. It has no job of its own.'), null);
            case 'pre-class-info':
                return $this->_scheduled(array(
                        'mmd_rolemanager_class_learner_mail'       => $this->__('Class learner emails (daily 10:00)'),
                        'mmd_rolemanager_class_learner_mail_sweep' => $this->__('Class learner emails check (hourly 07:30 to 21:30)'),
                    ),
                    Mage::getModel('mmd_rolemanager/classLearnerMail')->isEnabled() ? '' : $this->__('Class learner emails are switched off on this site.'));
            case 'reach-subscriber':
                return $this->_scheduled(array('mmd_marketing_reach_syncorders' => $this->__('New registrations to Hostinger Reach (hourly)')),
                    Mage::helper('mmd_marketing/reach')->isEnabled() ? '' : $this->__('Hostinger Reach is off on this site: no email is added to the list.'));
            case 'data-sanitisation':
                return $this->_scheduled(array('mmd_workflowguides_data_sanitisation' => $this->__('Data sanitisation (Sunday 02:00)')),
                    Mage::getModel('mmd_workflowguides/dataSanitisation')->isEnabled() ? '' : $this->__('Data Sanitisation is switched off on this site: nothing is masked.'));
            case 'newsletter':
                return $this->_scheduled(array(
                        'mmd_marketing_flyer_propose'    => $this->__('Flyer proposal (Monday and Thursday 10:00)'),
                        'mmd_marketing_flyer_ensureslot' => $this->__('Send day check (Sunday and Wednesday 10:00)'),
                        'mmd_marketing_flyer_followup'   => $this->__('Reminders and expiry (hourly)'),
                        'mmd_marketing_reach_senddue'    => $this->__('Send booked newsletters (every 5 minutes)'),
                        'mmd_marketing_reach_unsubscribebounced' => $this->__('Unsubscribe hard-bounced addresses (daily)'),
                    ),
                    Mage::helper('mmd_marketing/blastguard')->isEnabled() ? '' : $this->__('The newsletter is switched off on this site: no flyer is proposed or sent.'));
            case 'blog':
                return $this->_scheduled(array(
                        'mmd_blog_autoblog'    => $this->__('New blog post (daily 09:00)'),
                        'mmd_blog_publish_due' => $this->__('Publish and share (every 10 minutes)'),
                    ),
                    Mage::getStoreConfigFlag('mmd_blog/autoblog/enabled') ? '' : $this->__('The blog writer is switched off on this site: posts are written by hand only.'));
            case 'testimonials':
                return $this->_scheduled(array('mmd_reviews_testimonials' => $this->__('Testimonials (hourly)')),
                    Mage::getModel('mmd_reviews/testimonials')->isEnabled() ? '' : $this->__('The Testimonials workflow is switched off on this site: staff add testimonials by hand.'));
            case 'lead-capture':
                $draftsOn = Mage::getStoreConfigFlag('mmd_leads/draft_review/enabled') && Mage::helper('mmd_leads')->getDraftReviewers()
                    && ($this->isSg() || Mage::getStoreConfigFlag('mmd_leads/draft_review/allow_local_review_email'));
                return $this->_scheduled(array('mmd_leads_draft_review' => $this->__('AI reply drafts (every 5 minutes)')),
                    $draftsOn ? '' : $this->__('AI reply drafts are off on this site: each enquiry is still saved, emailed to staff and added to the newsletter list, and staff reply by hand.'));
            case 'class-evaluation-subflow':
                return $this->_scheduled(array('mmd_feedbackform_digest' => $this->__('Class Evaluation email and reviews (daily 18:30 and 22:30)')), '');
            case 'lms-course-reviews':
                return (string) Mage::getStoreConfig('mmd_company/api/kael_review_key', 0) !== '' || getenv('KAEL_REVIEW_API_KEY')
                    ? $this->_make('active', 'ok', $this->__('Runs the moment the LMS sends a learner\'s course feedback. It has no scheduled job here.'), null)
                    : $this->_make('inactive', 'off', $this->__('The key the LMS uses to send reviews is not set on this site.'), null);
            case 'swda-personal-form':
            case 'swda-company-form':
                return Mage::helper('mmd_swdaform/lms')->enabled() && Mage::getSingleton('courses/lmsOrderPush')->lmsConnection()
                    ? $this->_make('active', 'ok', $this->__('Runs the moment the form is submitted on the website. It has no scheduled job.'), null)
                    : $this->_make('inactive', 'off', $this->__('The hand-off to the LMS is off on this site: each form is emailed to the Finance and Operations teams.'), null);
            case 'invoice-request':
                return Mage::helper('mmd_quickbooks')->isReady()
                    ? $this->_make('active', 'manual', $this->__('WSQ requests go to the LMS when the order is placed or the SWDA form is submitted. Staff create the non-WSQ invoice from the order page. It has no scheduled job.'), null)
                    : $this->_make('inactive', 'off', $this->__('QuickBooks is not set up on this site, so a non-WSQ invoice cannot be made from the order (Company Setting → Integrations → QuickBooks). WSQ requests still go to the LMS.'), null);
            case 'class-reschedule':
                return $this->_make('active', 'ok', Mage::getStoreConfig('mmd_reschedule/automation/non_wsq_mode') === 'manual'
                    ? $this->__('WSQ requests go to the LMS the moment the learner submits; non-WSQ requests wait for staff (Reschedule Now). Jobs: Google Calendar clean-up (every minute); LMS retry (hourly).')
                    : $this->__('Runs the moment a learner submits the Class Reschedule Request form. Jobs: Google Calendar clean-up (every minute); LMS retry (hourly).'), null);
            case 'cert-request':
                return Mage::getSingleton('courses/lmsOrderPush')->lmsConnection()
                    ? $this->_make('active', 'ok', $this->__('Runs on submission. MMS handles C courses and TMS handles WSQ. TMS acceptance does not confirm email delivery.'), null)
                    : $this->_make('stopped', 'off', $this->__('The TMS connection is missing. WSQ and combined requests cannot finish. Non-funded requests still work in MMS.'), null);
            case 'certificate':
                return $this->_scheduled(array('mmd_certificate_auto_send' => $this->__('Certificate auto-send (daily 18:30)')),
                    Mage::getStoreConfigFlag('mmd/certificate/auto_enabled') ? '' : $this->__('Auto-send is off: staff send certificates from the class\'s Certificate page.'));
        }
        return $this->_make('active', 'manual', $this->__('This workflow runs when staff act. It has no scheduled job.'), null);
    }

    /**
     * A workflow run by jobs that are not every minute ($jobs: job code => name): Inactive when its
     * switch is off ($offDetail), Stopped when the last run of any of its jobs failed, else Active.
     * (No staleness check: these jobs run hours or days apart.)
     */
    protected function _scheduled(array $jobs, $offDetail)
    {
        $last = null;
        $bad  = null;
        foreach ($jobs as $code => $name) {
            $job = $this->_job($code);
            if ($job['last_success'] && (!$last || $job['last_success'] > $last)) {
                $last = $job['last_success'];
            }
            if (!$bad && $job['failed']) {
                $bad = array('job_failed:' . $code, $this->__('The job "%s" failed on its last run%s', $name, $job['message'] !== '' ? ': ' . $job['message'] : '.'));
            }
        }
        if ($offDetail !== '') {
            return $this->_make('inactive', 'off', $offDetail, $last);
        }
        if ($bad) {
            return $this->_make('stopped', $bad[0], $bad[1], $last);
        }
        return $this->_make('active', 'ok', $this->__('Running. Jobs: %s.', implode('; ', $jobs)), $last);
    }

    /** Admin → Registration and its Non-WSQ Registration Subflow: the job that turns a website order into a class. */
    public function registration()
    {
        // The switch that stops orders forming classes (CourseRunEnrolmentService; absent = on).
        $cf = Mage::getStoreConfig('mmd/class_formation/enabled');
        if ($cf !== null && $cf !== '' && !(int) $cf) {
            return $this->_make('inactive', 'off', $this->__('Orders do not form classes on this site.'), null);
        }
        // The TMS website order workflow has no job: the order is sent when it is placed (LmsOrderPush).
        $jobs = array(self::JOB_CLASS => $this->__('Create the class (every minute)'));
        $last = null;
        $bad  = null;
        foreach ($jobs as $code => $name) {
            $job = $this->_job($code);
            if ($job['last_success'] && (!$last || $job['last_success'] > $last)) {
                $last = $job['last_success'];
            }
            if ($bad) {
                continue;
            }
            if ($job['failed']) {
                $bad = array('job_failed:' . $code, $this->__('The job "%s" failed on its last run%s', $name, $job['message'] !== '' ? ': ' . $job['message'] : '.'));
            } elseif ($job['minutes'] === null) {
                $bad = array('job_never:' . $code, $this->__('The job "%s" has no finished run on record. Check that the scheduler (cron) is running on this server.', $name));
            } elseif ($job['minutes'] > self::STALE_MINUTES) {
                $bad = array('job_stale:' . $code, $this->__('The job "%s" has not finished a run in the last %s minutes. Check that the scheduler (cron) is running on this server.', $name, self::STALE_MINUTES));
            }
        }
        if ($bad) {
            return $this->_make('stopped', $bad[0], $bad[1], $last);
        }
        return $this->_make('active', 'ok', $this->__('Running. The last run of every scheduled job finished.'), $last);
    }

    protected function _make($state, $reason, $detail, $lastUtc)
    {
        $labels = array('active' => $this->__('Active'), 'inactive' => $this->__('Inactive'), 'stopped' => $this->__('Stopped'));
        return array(
            'state'    => $state,
            'reason'   => $reason,
            'label'    => $labels[$state],
            'detail'   => $detail,
            // Cron history is stored in UTC; shown in the site's own time.
            'last_run' => $lastUtc ? Mage::getModel('core/date')->date('j M Y, H:i', $lastUtc) : '',
        );
    }

    protected function _job($code)
    {
        $resource = Mage::getSingleton('core/resource');
        $read     = $resource->getConnection('core_read');
        $table    = $resource->getTableName('cron/schedule');
        $ok = $read->fetchRow(
            "SELECT MAX(finished_at) AS last_success, TIMESTAMPDIFF(MINUTE, MAX(finished_at), UTC_TIMESTAMP()) AS minutes
               FROM `$table` WHERE job_code = ? AND status = 'success'",
            array($code)
        );
        $lastRun = $read->fetchRow(
            "SELECT status, messages FROM `$table` WHERE job_code = ? AND status IN ('success', 'error')
              ORDER BY COALESCE(finished_at, executed_at) DESC, schedule_id DESC LIMIT 1",
            array($code)
        );
        return array(
            'last_success' => $ok && $ok['last_success'] ? $ok['last_success'] : null,
            'minutes'      => $ok && $ok['minutes'] !== null ? (int) $ok['minutes'] : null,
            'failed'       => $lastRun && $lastRun['status'] === 'error',
            'message'      => $lastRun ? trim(mb_substr(strtok((string) $lastRun['messages'], "\n"), 0, 200)) : '',
        );
    }

    /** A saved address list: commas, semicolons or new lines; valid addresses only, each once. */
    public function addresses($path)
    {
        return $this->cleanAddresses(Mage::getStoreConfig($path));
    }

    public function cleanAddresses($raw)
    {
        $out = array();
        foreach (preg_split('/[,;\s]+/', strtolower((string) $raw)) as $a) {
            if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) && !in_array($a, $out, true)) {
                $out[] = $a;
            }
        }
        return $out;
    }

    /**
     * The emails of a workflow: what, when, To, Cc and where staff edit them.
     * 'to' / 'cc' are either a plain text (a person, or "set in the TMS") or a list of addresses.
     */
    public function emailsForGuide($guideId)
    {
        $svc = 'MMD_RoleManager_Model_TrainerInvitationService';
        $staffAlert = function ($name, $when) {
            return array('name' => $name, 'kind' => 'alert', 'lane' => '', 'when' => $when,
                'to' => $this->addresses(self::ALERT_TO_PATH), 'cc' => $this->addresses(self::ALERT_CC_PATH),
                'note' => $this->addresses(self::ALERT_TO_PATH) ? '' : $this->__('No To address yet: no alert is sent until one is saved below'),
                'configure' => $this->__('To and Cc: the form below'));
        };
        list($ntTo, $ntCc) = $this->noTrainerAddresses();
        $noTrainerAlert = array('name' => $this->__('No trainer left to invite (escalation)'), 'kind' => 'alert', 'lane' => '',
            'when' => $this->__('When no approved trainer of the course is left to invite for a class (all invited and none accepted, none on the course, or the rest have no email or a clashing class); once until a trainer is invited again; from the live site only'),
            'to' => $ntTo, 'cc' => $ntCc,
            'note' => $ntTo ? '' : $this->__('No To address yet: no alert is sent until one is saved below'),
            'configure' => $this->__('To and Cc: the form below'));
        switch ($guideId) {
            case 'registration':
                $copy    = $this->cleanAddresses(Mage::getStoreConfig('sales_email/order/copy_to'));
                $copyHow = Mage::getStoreConfig('sales_email/order/copy_method') === 'copy' ? $this->__('each gets a separate copy') : $this->__('in Bcc');
                $rows = array(
                    array('name' => $this->__('Order confirmation'), 'kind' => 'email', 'lane' => '',
                        'when' => $this->__('When the learner completes checkout'),
                        'to' => $this->__('The learner'), 'cc' => $copy, 'note' => $copy ? $this->__('Copy list: %s', $copyHow) : '',
                        'configure' => $this->__('Copy list: the form below'),
                        'templates' => $this->templateLinks(array((int) Mage::getStoreConfig('sales_email/order/template')))),
                );
                return $rows;

            case 'wsq-registration':
                return array(
                    array('name' => $this->__('Order did not reach the LMS (escalation)'), 'kind' => 'alert', 'lane' => 'WSQ',
                        'when' => $this->__('Right after a funded order is placed or cancelled, when the LMS has not confirmed it holds the order (checked again %s seconds later)', MMD_Courses_Model_LmsOrderPush::RECHECK_SECS),
                        'to' => $this->addresses(self::LMS_ALERT_TO_PATH), 'cc' => $this->addresses(self::LMS_ALERT_CC_PATH),
                        'note' => $this->addresses(self::LMS_ALERT_TO_PATH) ? '' : $this->__('No To address yet: no alert is sent until one is saved below'),
                        'configure' => $this->__('To and Cc: the form below')),
                    array('name' => $this->__('Enrolment forms, enrolment result and Needs attention alerts'), 'kind' => 'email', 'lane' => 'WSQ',
                        'when' => $this->__('Sent by the LMS during its enrolment, not by this website'),
                        'to' => $this->__('Set in the LMS'), 'cc' => $this->__('Set in the LMS'), 'note' => '',
                        'configure' => $this->__('LMS → Training Provider → Templates → Order Enrolment Emails')),
                );

            case 'swda-personal-form':
            case 'swda-company-form':
                $teams = Mage::helper('mmd_email/teams');
                $company = $guideId === 'swda-company-form';
                return array(
                    array('name' => $this->__('Form not taken by the LMS (to staff)'), 'kind' => 'alert', 'lane' => 'WSQ',
                        'when' => $this->__('When a form is submitted and the LMS does not take it over, or has no class for it yet: the whole form with the reason') . ($company ? $this->__(', documents attached') : ''),
                        'to' => $teams->emails('finance') ?: array(MMD_SwdaForm_Helper_Data::FALLBACK_TO),
                        'cc' => $teams->emails('operations'), 'note' => '',
                        'configure' => $this->__('Company Setting → Teams (Finance, Operations)')),
                    array('name' => $company
                            ? $this->__('Form and document check, enrolment result, Enhanced SFEC form, company invoice, Needs attention alerts')
                            : $this->__('Enrolment result, proforma invoice, invoice for the net fee, Needs attention alerts'),
                        'kind' => 'email', 'lane' => 'WSQ',
                        'when' => $this->__('Sent by the LMS during its enrolment, not by this website'),
                        'to' => $this->__('Set in the LMS'), 'cc' => $this->__('Set in the LMS'), 'note' => '',
                        'configure' => $this->__('LMS → Training Provider → Templates → Order Enrolment Emails')),
                );

            case 'invoice-request':
                return array(
                    array('name' => $this->__('Reply to an emailed invoice request'), 'kind' => 'email', 'lane' => '',
                        'when' => $this->__('When an email asking for an invoice arrives: the SWDA Personal Form link, the SWDA Company Form link, and what to send for a non-WSQ invoice'),
                        'to' => $this->__('The sender'), 'cc' => $this->__('Set in n8n'), 'note' => '',
                        'configure' => $this->__('n8n → Email Automation v8 → Auto Reply (Invoice Request)')),
                    array('name' => $this->__('Proforma invoice, invoice for the net fee, company invoice'), 'kind' => 'email', 'lane' => 'WSQ',
                        'when' => $this->__('Sent by the LMS after it takes the order or the SWDA form, not by this website'),
                        'to' => $this->__('Set in the LMS'), 'cc' => $this->__('Set in the LMS'), 'note' => '',
                        'configure' => $this->__('LMS → Training Provider → Templates → Order Enrolment Emails')),
                    array('name' => $this->__('Non-WSQ invoice'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('After staff create it from the order page'),
                        'to' => $this->__('The learner or the company'), 'cc' => $this->__('Chosen by staff'),
                        'note' => $this->__('Sent by staff: the website does not email it'),
                        'configure' => $this->__('Not a template: the QuickBooks PDF')),
                );

            case 'nonwsq-registration':
                $row = $staffAlert($this->__('Workflow stopped alert'), $this->__('Checked every hour: sent when this workflow is Stopped, once a day for the same cause'));
                $row['templates'] = $this->templateLinks(array(self::ALERT_TEMPLATE));
                return array($row);

            case 'trainer-invitation':
            case 'trainer-assignment-subflow':
                $cc = $this->addresses(self::INVITE_CC_PATH);
                return array(
                    array('name' => $this->__('Trainer invitation (email and WhatsApp)'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->autoInviteOn()
                            ? $this->__('Within a minute of a learner joining a class with no trainer; every Monday 10:00 for classes still without one; when staff click Send Invitation')
                            : $this->__('When staff click Send Invitation (Automated Invitations is off)'),
                        'to' => $this->__('The invited trainer'), 'cc' => $cc,
                        'note' => $this->__('WhatsApp: a short message to the phone on the trainer\'s account, sent by the WhatsApp agent'),
                        'configure' => $this->__('Cc list: the form below. Switch: Class Management → All Classes → Automated Invitations'),
                        'templates' => $this->templateLinks(array(constant($svc . '::TPL_INVITE')))),
                    array('name' => $this->__('Invitation reminder (email and WhatsApp)'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('3 days after the invitation, once, when the trainer has not answered'),
                        'to' => $this->__('The invited trainer'), 'cc' => $cc,
                        'note' => $this->__('Unanswered 7 days after the invitation: it expires and the next trainer is invited'),
                        'configure' => $this->__('Same wording as the invitation, subject "Reminder: …"')),
                    array('name' => $this->__('Thank-you for accepting or declining'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('When the trainer accepts or declines'),
                        'to' => $this->__('The trainer'), 'cc' => $cc, 'note' => '',
                        'configure' => $this->__('Cc list: the form below'),
                        'templates' => $this->templateLinks(array(constant($svc . '::TPL_ACCEPT'), constant($svc . '::TPL_DECLINE')))),
                    $noTrainerAlert,
                );

            case 'pre-class-info':
                $classSite = Mage::getModel('mmd_rolemanager/classLearnerMail')->site();
                $classTo   = $classSite && !empty($classSite['to']) ? array($classSite['to']) : $this->__('The site\'s class-mail address');
                return array(
                    array('name' => $this->__('Final Class Confirmation'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('10:00, 7 days before a confirmed class; a class confirmed later (up to 09:00 on the class day) gets it within a minute or at the hourly check'),
                        'to' => $classTo, 'cc' => $this->__('The template\'s CC field'), 'note' => $this->__('Every learner of the class in Bcc'),
                        'configure' => $this->__('Email Templates'),
                        'templates' => $this->templateLinks(array(MMD_RoleManager_Model_ClassLearnerMail::TEMPLATE_FINAL))),
                    array('name' => $this->__('Welcome to LMS'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('10:00, 3 days before a confirmed class; a class confirmed later gets it within a minute, and an hourly check (07:30 to 21:30) sends it to anyone still missing it; latest 09:00 on the class day'),
                        'to' => $classTo, 'cc' => $this->__('The template\'s CC field'), 'note' => $this->__('Every learner of the class in Bcc'),
                        'configure' => $this->__('Email Templates'),
                        'templates' => $this->templateLinks(array(MMD_RoleManager_Model_ClassLearnerMail::TEMPLATE_WELCOME))),
                    array('name' => $this->__('Trainer copy of both emails'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('With each of the two emails above'),
                        'to' => $this->__('The class\'s trainer (an email of their own)'), 'cc' => '', 'note' => $this->__('Adds the Trainer checklist: take attendance every session and run the class survey before the class ends'),
                        'configure' => $this->__('Same templates; the checklist is added by the system')),
                );

            case 'class-reschedule':
                $teams = Mage::helper('mmd_email/teams');
                $staff = array_merge($teams->emails('finance'), $this->isSg() ? array(MMD_Reschedule_Model_Service::EXTRA_TO) : array());
                return array(
                    array('name' => $this->__('Class Reschedule Confirmation'), 'kind' => 'email', 'lane' => '',
                        'when' => $this->__('When the learner has been moved to the new class (status Success)'),
                        'to' => $this->__('The learner'),
                        'cc' => array_values(array_unique(array_merge($teams->emails('finance'), $teams->emails('operations')))),
                        'note' => $this->__('Course title, course code, original start date and new start date'),
                        'configure' => $this->__('Cc: the Finance and Operations teams (Company Setting → Teams)'),
                        'templates' => $this->templateLinks(array(MMD_Reschedule_Model_Service::CONFIRM_TEMPLATE))),
                    array('name' => $this->__('Class Reschedule Request (escalation)'), 'kind' => 'alert', 'lane' => '',
                        'when' => $this->__('When a request is not completed: the learner typed the details, the move failed, or the LMS has not answered'),
                        'to' => $staff, 'cc' => $teams->emails('operations'),
                        'note' => $staff ? '' : $this->__('No Finance team on this site: the alert goes to the site\'s lead mailbox'),
                        'configure' => $this->__('To the Finance team, Cc the Operations team (Company Setting → Teams)')),
                );

            case 'cert-request':
                $recipient = array('kind' => 'email', 'to' => $this->__('Registered learner email'), 'cc' => array(), 'note' => '');
                return array(
                    $recipient + array('name' => $this->__('Funded certificate links'), 'lane' => 'TMS',
                        'when' => $this->__('TMS finds eligible WSQ certificates'), 'configure' => $this->__('TMS certificate request template')),
                    $recipient + array('name' => $this->__('Non-funded certificate links'), 'lane' => 'MMS',
                        'when' => $this->__('MMS has one or more eligible C-course links'), 'configure' => $this->__('MMS Email Templates'),
                        'templates' => $this->templateLinks(array('Certificate Request - Non-funded Courses'))),
                    $recipient + array('name' => $this->__('No competent record'), 'lane' => 'MMS or TMS',
                        'when' => $this->__('One registered address matches but no eligible certificate is available'),
                        'configure' => $this->__('MMS Email Templates or TMS certificate request template'),
                        'templates' => $this->templateLinks(array('Certificate Request - No Competent Record'))),
                );
            case 'certificate':
                $cert = Mage::helper('mmd_certificate');
                return array(
                    array('name' => $cert->certificateName(), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => Mage::getStoreConfigFlag('mmd/certificate/auto_enabled')
                            ? $this->__('18:30 after the class (auto-send), or when staff click Send to All / Send Selected')
                            : $this->__('When staff click Send to All / Send Selected (auto-send is off)'),
                        'to' => $this->__('The learner'), 'cc' => $cert->certificateBcc(),
                        'note' => $this->__('Reply-To %s; the Cc column lists the Bcc', $cert->certificateReplyTo()),
                        'configure' => $this->__('Set in code (Certificate module)')),
                );

            case 'class-evaluation-subflow':
                return array(
                    array('name' => $this->__('Class Evaluation'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('18:30 on the class\'s last day (22:30 for a class still running at 18:30), when learners gave feedback through the class QR'),
                        'to' => $this->__('The class\'s trainer (the Cc list when the trainer has no email)'),
                        'cc' => Mage::getModel('mmd_feedbackform/cron_digest')->siteCc(), 'note' => '',
                        'configure' => $this->__('Set in code (FeedbackForm digest)')),
                );
        }
        return array();
    }

    /**
     * Edit links of Email Templates rows, by template code or id: [ ['label' => ..., 'url' => ...] ].
     * A code with no row on this site is left out (its built-in wording is in use).
     */
    public function templateLinks(array $codesOrIds)
    {
        $links = array();
        foreach ($codesOrIds as $ref) {
            $tpl = Mage::getModel('core/email_template');
            is_int($ref) ? $tpl->load($ref) : $tpl->loadByCode($ref);
            if ($tpl->getId()) {
                $links[] = array(
                    'label' => (string) $tpl->getTemplateCode(),
                    'url'   => Mage::helper('adminhtml')->getUrl('adminhtml/system_email_template/edit', array('id' => $tpl->getId())),
                );
            }
        }
        return $links;
    }
}
