<?php
class MMD_WorkflowGuides_Adminhtml_WorkflowguidesController extends Mage_Adminhtml_Controller_Action
{
    protected function _isAllowed()
    {
        return Mage::helper('mmd_workflowguides')->isAllowed();
    }

    public function indexAction()
    {
        $this->loadLayout()
             ->_title($this->__('Agentic Workflows'));
        $this->renderLayout();
    }

    /**
     * Agentic Workflows → <workflow> → Execution: the runs of one workflow, newest first, each with its
     * steps (JSON). ?status=success|waiting|error, ?q=<text>, ?before=<id> for older ones, ?sync=1 to bring the
     * waiting runs up to date first. Admin and Training Provider only: the runs name learners.
     */
    public function executionsAction()
    {
        $out   = array('ok' => false);
        $guide = (string) $this->getRequest()->getParam('guide');
        $plans = MMD_WorkflowGuides_Model_Execution::plans();
        if (isset($plans[$guide]) && Mage::helper('mmd_rolemanager')->isRoleAllowed(array('admin', 'training_provider'))
            && ($guide !== 'cert-request' || Mage::helper('mmd_workflowguides/status')->isSg())) {
            $model = Mage::getModel('mmd_workflowguides/execution');
            if ($this->getRequest()->getParam('sync')) {
                $model->refresh($guide);
            }
            $search = trim(mb_substr((string) $this->getRequest()->getParam('q'), 0, 100));
            if ($guide === 'cert-request') $search = preg_replace('/^C-(?=\d)/i', 'C', $search);
            $out = array('ok' => true, 'unit' => $plans[$guide]['unit'], 'keep_days' => MMD_WorkflowGuides_Model_Execution::KEEP_DAYS)
                + $model->page($guide, (string) $this->getRequest()->getParam('status'), (string) $this->getRequest()->getParam('before'), 50,
                    $search);
        }
        $this->getResponse()->setHeader('Content-Type', 'application/json', true)->setBody(json_encode($out));
    }

    /**
     * Agentic Workflows → <workflow> → Email alerts: save the email lists that workflow's form shows
     * (see MMD_WorkflowGuides_Helper_Status::recipientFields()). Only the posted fields are saved,
     * so one workflow's form never clears another workflow's lists. Admin and Training Provider only.
     */
    public function saveRecipientsAction()
    {
        $guide = preg_replace('/[^a-z0-9-]/', '', (string) $this->getRequest()->getPost('guide', 'registration'));
        $back  = array('guide' => $guide !== '' ? $guide : 'registration', 'tab' => 'emails');
        if (!$this->getRequest()->isPost() || !$this->_validateFormKey()
            || !Mage::helper('mmd_rolemanager')->isRoleAllowed(array('admin', 'training_provider'))) {
            $this->_getSession()->addError($this->__('The lists were not saved.'));
            return $this->_redirect('*/*/index', $back);
        }
        $helper = Mage::helper('mmd_workflowguides/status');
        $lists = array();
        foreach (MMD_WorkflowGuides_Helper_Status::recipientFields() as $field => $path) {
            $raw = $this->getRequest()->getPost($field);
            if ($raw === null) {
                continue;
            }
            $raw   = (string) $raw;
            $clean = $helper->cleanAddresses($raw);
            if (count($clean) !== count(array_filter(preg_split('/[,;\s]+/', $raw), 'strlen'))) {
                $this->_getSession()->addError($this->__('One of the addresses is not a valid email address. Nothing was saved.'));
                return $this->_redirect('*/*/index', $back);
            }
            // Magento splits the order copy list on a bare comma.
            $lists[$path] = implode($path === MMD_WorkflowGuides_Helper_Status::ORDER_COPY_PATH ? ',' : ', ', $clean);
        }
        foreach ($lists as $path => $value) {
            Mage::getModel('core/config')->saveConfig($path, $value, 'default', 0);
        }
        Mage::app()->getCacheInstance()->cleanType('config');
        $this->_getSession()->addSuccess($this->__('The email lists were saved.'));
        return $this->_redirect('*/*/index', $back);
    }
}
