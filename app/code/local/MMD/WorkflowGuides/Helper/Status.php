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

    /** To / Cc of the "no trainer left to invite" alert: its own lists, else the staff alert lists. */
    public function noTrainerAddresses()
    {
        $to = $this->addresses(self::NO_TRAINER_TO_PATH);
        if (!$to) return array($this->addresses(self::ALERT_TO_PATH), $this->addresses(self::ALERT_CC_PATH));
        return array($to, $this->addresses(self::NO_TRAINER_CC_PATH));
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
                    : $this->_make('inactive', 'off', $this->__('Sending WSQ orders to the LMS is off on this site (mmd/lms_order_trigger/enabled).'), null);
            case 'trainer-invitation':
            case 'trainer-assignment-subflow':
                return $this->_scheduled('mmd_rolemanager_trainer_invitation', $this->__('Trainer invitations (Monday 10:00); reminders after 3 days and expiry after 7 days (checked hourly)'),
                    $this->autoInviteOn() ? '' : $this->__('Automated Invitations is off: invitations go out only when staff click Send Invitation (switch: Class Management → All Classes).'));
            case 'trainer-ranking-subflow':
                return $this->_make('active', 'ok', $this->__('Worked out each time an invitation goes out. It has no job of its own.'), null);
            case 'pre-class-info':
                return $this->_scheduled('mmd_rolemanager_class_learner_mail', $this->__('Class learner emails (daily 10:00; hourly check 07:30 to 21:30)'),
                    Mage::getModel('mmd_rolemanager/classLearnerMail')->isEnabled() ? '' : $this->__('Class learner emails are switched off on this site (mmd/class_learner_mail/enabled).'));
            case 'lesson-delivery':
                return $this->_scheduled('mmd_feedbackform_digest', $this->__('Reviews and Class Evaluation (daily 18:30)'), '');
            case 'certificate':
                return $this->_scheduled('mmd_certificate_auto_send', $this->__('Certificate auto-send (daily 18:30)'),
                    Mage::getStoreConfigFlag('mmd/certificate/auto_enabled') ? '' : $this->__('Auto-send is off: staff send certificates from the class\'s Certificate page.'));
        }
        return $this->_make('active', 'manual', $this->__('This workflow runs when staff act. It has no scheduled job.'), null);
    }

    /**
     * A workflow run by one job that is not every minute: Inactive when its switch is off ($offDetail),
     * Stopped when its last run failed, else Active. (No staleness check: these jobs run days apart.)
     */
    protected function _scheduled($code, $name, $offDetail)
    {
        $job = $this->_job($code);
        if ($offDetail !== '') {
            return $this->_make('inactive', 'off', $offDetail, $job['last_success']);
        }
        if ($job['failed']) {
            return $this->_make('stopped', 'job_failed:' . $code, $this->__('The job "%s" failed on its last run%s', $name, $job['message'] !== '' ? ': ' . $job['message'] : '.'), $job['last_success']);
        }
        return $this->_make('active', 'ok', $this->__('Running. Job: %s.', $name), $job['last_success']);
    }

    /** Admin → Registration and its Non-WSQ Registration Subflow: the job that turns a website order into a class. */
    public function registration()
    {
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
            'when' => $this->__('When every approved trainer of the course has been invited for a class and none accepted; once until a trainer is invited again'),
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
                return array(
                    array('name' => $this->__('Final Class Confirmation'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('10:00, 7 days before a confirmed class'),
                        'to' => $this->__('The learners (Bcc)'), 'cc' => $this->__('The template\'s CC field'), 'note' => '',
                        'configure' => $this->__('Email Templates'),
                        'templates' => $this->templateLinks(array(MMD_RoleManager_Model_ClassLearnerMail::TEMPLATE_FINAL))),
                    array('name' => $this->__('Welcome to LMS'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('10:00, 3 days before a confirmed class; a class confirmed later gets it within a minute, and an hourly check (07:30 to 21:30) sends it to anyone still missing it; latest 09:00 on the class day'),
                        'to' => $this->__('The learners (Bcc)'), 'cc' => $this->__('The template\'s CC field'), 'note' => '',
                        'configure' => $this->__('Email Templates'),
                        'templates' => $this->templateLinks(array(MMD_RoleManager_Model_ClassLearnerMail::TEMPLATE_WELCOME))),
                    array('name' => $this->__('Trainer copy of both emails'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('With each of the two emails above'),
                        'to' => $this->__('The class\'s trainer (an email of their own)'), 'cc' => '', 'note' => $this->__('Adds the Trainer checklist: take attendance every session and run the class survey before the class ends'),
                        'configure' => $this->__('Same templates; the checklist is added by the system')),
                );

            case 'lesson-delivery':
                $cc = array('SG' => 'angch@, tansc@', 'MY' => 'angch@, saeid@', 'GH' => 'angch@, siraj@');
                $site = Mage::helper('mmd_mobileapi')->countryCode();
                return array(
                    array('name' => $this->__('Class Evaluation'), 'kind' => 'email', 'lane' => 'Non-WSQ',
                        'when' => $this->__('18:30 on the class\'s last day'),
                        'to' => $this->__('The class\'s trainer'), 'cc' => isset($cc[$site]) ? $cc[$site] : '', 'note' => '',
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
