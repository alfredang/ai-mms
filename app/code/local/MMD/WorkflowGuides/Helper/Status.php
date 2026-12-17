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
        );
    }

    public function recipientLabel($field)
    {
        switch ($field) {
            case 'order_copy':
                return $this->__('Order confirmation: copy list (%s)', Mage::getStoreConfig('sales_email/order/copy_method') === 'copy' ? $this->__('separate copy') : $this->__('Bcc'));
            case 'alert_to':     return $this->__('Workflow stopped alert: To');
            case 'alert_cc':     return $this->__('Workflow stopped alert: Cc');
            case 'lms_alert_to': return $this->__('Order did not reach the TMS: To');
            case 'lms_alert_cc': return $this->__('Order did not reach the TMS: Cc');
            case 'invite_cc':    return $this->__('Trainer invitation: Cc');
        }
        return $field;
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
                return $this->registration();
            case 'assign-trainer':
                return $this->_scheduled('mmd_rolemanager_trainer_invitation', $this->__('Trainer invitations (Monday and Thursday 10:00)'),
                    $this->autoInviteOn() ? '' : $this->__('Automated Invitations is off: invitations go out only when staff click Send Invitation.'));
            case 'feedback':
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

    /** Admin → Registration: the jobs that turn a website order into a class. */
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
        if ($guideId !== 'registration') {
            return array();
        }
        $tmsEdit   = $this->__('TMS → Training Provider → Templates → Order Enrolment Emails');
        $tmsTeams  = $this->__('The Cc list of the TMS email template');
        $copy      = $this->cleanAddresses(Mage::getStoreConfig('sales_email/order/copy_to'));
        $copyHow   = Mage::getStoreConfig('sales_email/order/copy_method') === 'copy' ? $this->__('each gets a separate copy') : $this->__('in Bcc');
        $rows = array(
            array('name' => $this->__('Order confirmation'), 'kind' => 'email', 'lane' => '',
                'when' => $this->__('When the learner completes checkout'),
                'to' => $this->__('The learner'), 'cc' => $copy, 'note' => $copy ? $this->__('Copy list: %s', $copyHow) : '',
                'configure' => $this->__('Copy list: the form below'),
                'templates' => $this->templateLinks(array((int) Mage::getStoreConfig('sales_email/order/template')))),
        );
        if ($this->isSg()) {
            $rows[] = array('name' => $this->__('SWDA enrolment form to the learner'), 'kind' => 'email', 'lane' => 'WSQ',
                'when' => $this->__('When a self-sponsored order has joined its class'),
                'to' => $this->__('The buyer of the order'), 'cc' => $tmsTeams, 'note' => '', 'configure' => $tmsEdit);
            $rows[] = array('name' => $this->__('Company enrolment form to the company'), 'kind' => 'email', 'lane' => 'WSQ',
                'when' => $this->__('When a company-sponsored order is received'),
                'to' => $this->__('The company contact on the order'), 'cc' => $tmsTeams, 'note' => '', 'configure' => $tmsEdit);
            $rows[] = array('name' => $this->__('Submitted form to staff'), 'kind' => 'alert', 'lane' => 'WSQ',
                'when' => $this->__('Every time a learner or a company submits the form; documents attached'),
                'to' => $this->__('The To list of the TMS template'), 'cc' => $this->__('The Cc list of the TMS template'), 'note' => '', 'configure' => $tmsEdit);
            $rows[] = array('name' => $this->__('Order did not reach the TMS (escalation)'), 'kind' => 'alert', 'lane' => 'WSQ',
                'when' => $this->__('Right after a funded order is placed or cancelled, when the TMS has not confirmed it holds the order (checked again %s seconds later)', MMD_Courses_Model_LmsOrderPush::RECHECK_SECS),
                'to' => $this->addresses(self::LMS_ALERT_TO_PATH), 'cc' => $this->addresses(self::LMS_ALERT_CC_PATH),
                'note' => $this->addresses(self::LMS_ALERT_TO_PATH) ? '' : $this->__('No To address yet: no alert is sent until one is saved below'),
                'configure' => $this->__('To and Cc: the form below'));
            $rows[] = array('name' => $this->__('Order needs attention alert'), 'kind' => 'alert', 'lane' => 'WSQ',
                'when' => $this->__('When an order stops at Needs attention in the TMS; once a day for each order'),
                'to' => $this->__('The To list of the TMS template'), 'cc' => $this->__('The Cc list of the TMS template'), 'note' => '', 'configure' => $tmsEdit);
        }
        $rows[] = array('name' => $this->__('Trainer invitation'), 'kind' => 'email', 'lane' => 'Non-WSQ',
            'when' => $this->autoInviteOn()
                ? $this->__('Monday and Thursday at 10:00, for each class with learners and no trainer; also when staff click Send Invitation')
                : $this->__('When staff click Send Invitation (Automated Invitations is off)'),
            'to' => $this->__('The invited trainer'), 'cc' => $this->addresses(self::INVITE_CC_PATH),
            'note' => $this->__('The trainer\'s accept and decline replies get a thank-you email with the same Cc'),
            'configure' => $this->__('Cc list: the form below. Switch: Class Management → All Classes → Automated Invitations'),
            'templates' => $this->templateLinks(array(MMD_RoleManager_Model_TrainerInvitationService::TPL_INVITE,
                MMD_RoleManager_Model_TrainerInvitationService::TPL_ACCEPT, MMD_RoleManager_Model_TrainerInvitationService::TPL_DECLINE)));
        $rows[] = array('name' => $this->__('Workflow stopped alert'), 'kind' => 'alert', 'lane' => '',
            'when' => $this->__('Checked every hour: sent when this workflow is Stopped, once a day for the same cause'),
            'to' => $this->addresses(self::ALERT_TO_PATH), 'cc' => $this->addresses(self::ALERT_CC_PATH),
            'note' => $this->addresses(self::ALERT_TO_PATH) ? '' : $this->__('No To address yet: no alert is sent until one is saved below'),
            'configure' => $this->__('To and Cc: the form below'),
            'templates' => $this->templateLinks(array(self::ALERT_TEMPLATE)));
        return $rows;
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
