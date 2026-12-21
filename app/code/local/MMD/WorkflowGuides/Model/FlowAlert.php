<?php
/**
 * Hourly: when the Non-WSQ Registration workflow is Stopped (MMD_WorkflowGuides_Helper_Status), email
 * the "workflow stopped" alert, once a day for the same cause. To and Cc are saved on the Agentic
 * Workflows page (Non-WSQ Registration → Email Alerts); the wording is the email template "Agentic Workflow Stopped
 * Alert" (System → Email Templates), else the locale file mmd/sop_flow_stopped.html.
 * No To address, or not the live site: nothing is sent. Changes nothing else.
 */
class MMD_WorkflowGuides_Model_FlowAlert
{
    const LAST_KEY_PATH = 'mmd/sop_alert/last_key';
    const LOG_FILE      = 'sop-flow-alert.log';

    public function run()
    {
        try {
            $done = $this->check(false);
        } catch (Exception $e) {
            $done = 'ERROR ' . $e->getMessage();
        }
        Mage::log($done, null, self::LOG_FILE, true);
        $this->_execution($done);
    }

    /** Execution log (Non-WSQ Registration → Execution): a stopped workflow, one run a day per cause. */
    private function _execution($done)
    {
        try {
            $status = Mage::helper('mmd_workflowguides/status')->registration();
        } catch (Exception $e) {
            return;
        }
        if ($status['state'] !== 'stopped' || strpos($done, 'already alerted') !== false) return;
        MMD_WorkflowGuides_Model_Execution::log('nonwsq-registration', array(
            'ref'     => 'stopped:' . Mage::getModel('core/date')->date('Y-m-d') . ':' . $status['reason'],
            'subject' => 'Workflow stopped', 'trigger' => 'Hourly check',
        ), array('job' => array('error', $status['detail']),
            'alert' => strpos($done, 'sent "') === 0 ? array('ok', ucfirst($done)) : array('error', preg_replace('/^(ERROR|stopped, not sent:)\s*/', 'Not sent: ', $done))));
    }

    /** One check. $dryRun reports what would be sent and sends nothing. $previewTo sends the wording to one address. */
    public function check($dryRun = true, $previewTo = '')
    {
        $helper = Mage::helper('mmd_workflowguides/status');
        $status = $helper->registration();
        if ($status['state'] !== 'stopped' && $previewTo === '') {
            return 'ok: Registration is ' . $status['label'];
        }
        $to = $previewTo !== '' ? $helper->cleanAddresses($previewTo) : $helper->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_TO_PATH);
        $cc = $previewTo !== '' ? array() : array_values(array_diff($helper->addresses(MMD_WorkflowGuides_Helper_Status::ALERT_CC_PATH), $to));
        if (!$to) {
            return 'stopped, not sent: no To address saved (' . $status['detail'] . ')';
        }
        // Every cause alerted today is kept ("<date>:<reason>|<reason>…"), so each cause is sent once a
        // day even when the cause changes back and forth.
        $today = Mage::getModel('core/date')->date('Y-m-d');
        $sent  = $this->_sentToday($today);
        if ($previewTo === '' && in_array($status['reason'], $sent, true)) {
            return 'stopped, already alerted today: ' . $status['reason'];
        }
        $key = $today . ':' . implode('|', array_merge($sent, array($status['reason'])));
        $mail = $this->render($status);
        if ($dryRun) {
            return 'would send "' . $mail['subject'] . '" to ' . implode(', ', $to) . ($cc ? ' cc ' . implode(', ', $cc) : '');
        }
        // Local copies of the database hold the live Gmail account: only the live site sends.
        if ($previewTo === '' && !Mage::getModel('mmd_rolemanager/classLearnerMail')->isProductionSite()) {
            return 'stopped, not sent: this is not the live site';
        }
        $first = array_shift($to);
        Mage::helper('mmd_email/gmail')->send($first, $mail['subject'], $mail['html'], '', array_merge($to, $cc));
        if ($previewTo === '') {
            Mage::getModel('core/config')->saveConfig(self::LAST_KEY_PATH, $key, 'default', 0);
        }
        return 'sent "' . $mail['subject'] . '" to ' . $first;
    }

    public function render(array $status)
    {
        $tpl = Mage::getModel('core/email_template')->loadByCode(MMD_WorkflowGuides_Helper_Status::ALERT_TEMPLATE);
        if (!$tpl->getId()) {
            $tpl = Mage::getModel('core/email_template')->loadDefault('mmd_sop_flow_stopped');
        }
        $vars = array(
            'workflow' => 'Non-WSQ Registration',
            'reason'   => $status['detail'],
            'last_run' => $status['last_run'] !== '' ? $status['last_run'] : 'none on record',
            'link'     => Mage::helper('adminhtml')->getUrl('adminhtml/workflowguides/index', array('guide' => 'nonwsq-registration', '_nosecret' => true)),
            'site'     => (string) Mage::getStoreConfig('general/store_information/name'),
        );
        return array(
            'subject' => trim(preg_replace('/\s+/', ' ', $tpl->getProcessedTemplateSubject($vars))),
            'html'    => $tpl->getProcessedTemplate($vars),
        );
    }

    /** The causes already alerted on $today. */
    protected function _sentToday($today)
    {
        $key = $this->_lastKey();
        if (strpos($key, $today . ':') !== 0) return array();
        return array_values(array_filter(explode('|', substr($key, strlen($today) + 1)), 'strlen'));
    }

    /** Read straight from the table: the config cache can be an hour behind. */
    protected function _lastKey()
    {
        $resource = Mage::getSingleton('core/resource');
        return (string) $resource->getConnection('core_read')->fetchOne(
            'SELECT value FROM `' . $resource->getTableName('core/config_data') . "` WHERE scope = 'default' AND scope_id = 0 AND path = ?",
            array(self::LAST_KEY_PATH)
        );
    }
}
